import {inject, Injectable, OnDestroy, signal} from '@angular/core';
import {libloader} from "../../../services/libloader.service";
import {asapScheduler, firstValueFrom, Subject} from "rxjs";
import {
    BpmnElementI,
    BpmnEventI,
    BpmnInstanceI,
    DiagramItemChangeI,
    DiagramItemI,
    DiagramLinkChangeI,
    DiagramNextItemI,
    DiagramOptionsI,
    DiagramReferenceElementI,
    DiagramReferenceI,
    DiagramReferencePositionT,
    DiagramHostEditorI,
    DiagramReferenceElementRequestI
} from "../interfaces/spicediagrams.interfaces";
import {model} from "../../../services/model.service";
import {metadata} from "../../../services/metadata.service";

declare var BpmnJS, SpiceBpmnModules;

@Injectable()
export class SpiceDiagramService implements OnDestroy {
    /**
     * holds the element types
     */
    public elementTypes: {taskType: string, bpmnType: string, eventDefinitionType?: string}[] = [
        {taskType: 'regular' , bpmnType: 'bpmn:IntermediateThrowEvent'},
        {taskType: 'end' , bpmnType: 'bpmn:EndEvent'},
        {taskType: 'start' , bpmnType: 'bpmn:StartEvent'},
        {taskType: 'gateway_decision' , bpmnType: 'bpmn:ExclusiveGateway'},
        {taskType: 'gateway_email_event' , bpmnType: 'bpmn:IntermediateThrowEvent'},
        {taskType: 'email_event_open' , bpmnType: 'bpmn:IntermediateCatchEvent', eventDefinitionType: 'bpmn:MessageEventDefinition'},
        {taskType: 'email_event_bounce' , bpmnType: 'bpmn:IntermediateCatchEvent', eventDefinitionType: 'bpmn:SignalEventDefinition'},
        {taskType: 'email_event_handle' , bpmnType: 'bpmn:IntermediateThrowEvent'},
        {taskType: 'email_event_opt_out' , bpmnType: 'bpmn:IntermediateThrowEvent'},
        {taskType: 'timer' , bpmnType: 'bpmn:IntermediateCatchEvent', eventDefinitionType: 'bpmn:TimerEventDefinition'},
    ];

    /**
     * the module to be used for editing
     */
    public module: string;

    /**
     * holds the diagram
     * @private
     */
    public bpmnJS: BpmnInstanceI;
    /**
     * holds the diagram listeners to remove them on destroy
     * @private
     */
    private diagramListeners: { event: string, listener: any }[] = [];
    /**
     * holds the diagram items
     * @private
     */
    private items: DiagramItemI[] = [];
    /**
     * holds the diagram types
     * @private
     */
    public types = [];
    /**
     * emit on item delete
     */
    public latestDeletedItemId = signal<string>(undefined);
    /**
     * holds the lastest created item
     */
    public latestCreatedItem = signal<DiagramItemI>(undefined);
    /**
     * holds the lastest created link between two items
     */
    public latestLinkChange = signal<DiagramLinkChangeI>(undefined);
    /**
     * holds the lastest created link between two items
     */
    public latestItemChange = signal<DiagramItemChangeI>(undefined);
    /**
     * holds the diagram data
     */
    public diagramData = signal<{svg: string, xml: string}>(undefined);
    /**
     * temporarily hold the type id after drag start or click from the palette and wait until the shape.added event is fired
     * @private
     */
    private currentAddingTypeId: string;
    /**
     * temporarily hold the item id after drag start or click from the palette and wait until the shape.added event is fired
     * @private
     */
    private currentAddingItem: { id: string; name: string, description?: string };
    /**
     * while changing the item type in the diagram, ignore handling the 'add' and 'delete' events
     * @private
     */
    private isChangingItemTypeId: string;

    /**
     * true while elements of records and their groups are drawn by the diagram itself, so they do not ask for a record
     */
    private isDrawingReferenceShape: boolean = false;

    /**
     * the elements that stand for records and are completed in the diagram when it is loaded first, undefined to leave the elements of records as they are
     */
    private referenceElements: DiagramReferenceElementI[] | undefined;

    /**
     * true once the diagram was completed with its items and records, later loads keep what the user changed
     */
    private isCompleted = false;

    /**
     * the component around the diagram that decides which elements link to records and selects their records, missing when all elements are items
     */
    private host = inject(SpiceDiagramHostService, {optional: true});

    constructor(private libLoader: libloader,
                private metadata: metadata,
                private model: model) {
    }

    /**
     * @return boolean if custom types array is passed
     */
    get hasCustomTypes(): boolean {
        return this.types.length > 0;
    }

    /**
     * @return boolean if the diagram library was loaded
     */
    get isLoaded(): boolean {
        return !!this.bpmnJS;
    }

    /**
     * destroy the diagram
     */
    public ngOnDestroy() {
        if (this.bpmnJS) {
            this.bpmnJS.destroy();
        }
    }

    /**
     * set the items for the diagram
     * @param items
     */
    public setItems(items: DiagramItemI[]) {
        this.items = items;
    }

    /**
     * set the elements that stand for records, drawn into the diagram when it is loaded first
     * @param referenceElements
     */
    public setReferenceElements(referenceElements: DiagramReferenceElementI[] | undefined): void {
        this.referenceElements = referenceElements;
    }

    /**
     * load the diagram data from the workflow tasks
     */
    public loadData(xml: string) {

        if (!this.isLoaded) return;

        this.clearDiagram();

        this.createDiagram(xml).then(() => {
            const isChanged = !this.isCompleted && this.completeDiagram(!!xml);
            this.isCompleted = true;
            this.activate();
            this.bpmnJS.get('canvas').zoom('fit-viewport');
            if (isChanged) this.saveDiagramData();
        });
    }

    /**
     * deactivate the listeners and clear the diagram
     */
    public clearDiagram() {
        this.deactivate();
        this.bpmnJS.clear();
    }

    /**
     * get item next items
     * @param item
     * @private
     */
    private getItemNextItems(item: DiagramItemI): DiagramNextItemI[] {
        return item.nextItems;
    }

    /**
     * create new diagram instance and attach it to the container
     * @param container
     * @param options
     */
    public initialize(container: HTMLElement, options?: DiagramOptionsI) {

        const resSubject = new Subject<boolean>();
        firstValueFrom(this.libLoader.loadLib('bpmn-js')).then(
            res => {

                if (!res.loaded) {
                    resSubject.next(false);
                    return;
                }

                this.bpmnJS = new BpmnJS({
                    keyboard: {bindTo: container},
                    spiceDiagram: {
                        taskTypes: this.types,
                        elementTypes: this.elementTypes,
                        paletteTaskTypes: options?.hideCreateItemButtonsInPalette ? [] : this.types
                    },
                    moddleExtensions: {
                        spice: {
                            name: 'SpiceDiagram', prefix: 'spice', xml: {'tagAlias': 'lowerCase'},
                            types: [{
                                name: 'SpiceDiagramDetails', superClass: ['Element'],
                                properties: [
                                    {name: 'taskId', isAttr: true, type: 'String'},
                                    {name: 'icon', isAttr: true, type: 'String'},
                                    {name: 'taskType', isAttr: true, type: 'String'},
                                    {name: 'referenceModule', isAttr: true, type: 'String'},
                                    {name: 'referenceId', isAttr: true, type: 'String'},
                                    {name: 'referencePosition', isAttr: true, type: 'String'},
                                    {name: 'referenceGroup', isAttr: true, type: 'String'}
                                ]
                            }]
                        }
                    },
                    additionalModules: [SpiceBpmnModules.init]
                });

                this.bpmnJS.attachTo(container);

                resSubject.next(true);
            }
        ).finally(
            () => resSubject.complete()
        );

        return resSubject.asObservable();
    }

    /**
     * save diagram XML data to the workflow field, once the running diagram command is finished
     */
    public saveDiagramData() {
        // a remove event fires in the middle of the delete command, exporting right away keeps the removed element in the xml
        asapScheduler.schedule(() => this.exportDiagramData().then(data => {
            if (data.xml != this.diagramData()?.xml) this.diagramData.set(data);
        }));
    }

    /**
     * the xml of the diagram and its picture, where each shape carries the id of its item or of the record it stands for
     */
    private exportDiagramData(): Promise<{svg: string, xml: string}> {
        return this.bpmnJS.saveXML().then(({xml}) =>
            this.bpmnJS.saveSVG().then(({svg}) => ({xml, svg: this.markSvgShapes(svg)}))
        );
    }

    /**
     * sets the id of its item or of its record on each shape of the picture, the viewer opens them from it
     * @param svg
     */
    private markSvgShapes(svg: string): string {
        const svgDoc = new DOMParser().parseFromString(svg, 'image/svg+xml');
        const elements: BpmnElementI[] = this.bpmnJS.get('elementRegistry').filter((e: BpmnElementI) => e.type != 'label' && (!!e.businessObject?.$attrs?.taskId || !!e.businessObject?.$attrs?.referenceId));

        elements.forEach(element => {
            const svgElement = svgDoc.querySelector(`g[data-element-id="${element.id}"]`);
            const attrs = element.businessObject.$attrs;
            if (!svgElement) return;

            if (attrs.referenceId) {
                svgElement.setAttribute('data-reference-module', attrs.referenceModule ?? '');
                svgElement.setAttribute('data-reference-id', attrs.referenceId);
            } else if (this.items.some(item => item.id == attrs.taskId)) {
                svgElement.setAttribute('data-task-id', attrs.taskId);
            }
        });

        return 'data:image/svg+xml;base64,' + btoa(new XMLSerializer().serializeToString(svgDoc));
    }

    /**
     * draws the items into a diagram without xml and the elements of the records into any diagram, true if the diagram changed
     * @param hasXml
     */
    private completeDiagram(hasXml: boolean): boolean {
        const isDrawn = !hasXml && this.drawItems();
        const isSynced = this.syncReferenceElements();
        return isDrawn || isSynced;
    }

    /**
     * draws all items with their connections, column by column along the connections, true if there was an item
     */
    private drawItems(): boolean {
        if (this.items.length == 0) return false;

        const columns = this.getItemColumns();
        const rowCounts = new Map<number, number>();
        const shapes = new Map<string, BpmnElementI>();

        this.items.forEach(item => {
            const column = columns.get(item.id);
            const row = rowCounts.get(column) ?? 0;
            rowCounts.set(column, row + 1);
            shapes.set(item.id, this.createItemShape(item, {x: 250 + column * 180, y: 150 + row * 120}));
        });

        const modeling = this.bpmnJS.get('modeling');
        this.items.forEach(item => (item.nextItems ?? []).forEach(next => {
            if (shapes.has(next.id)) modeling.connect(shapes.get(item.id), shapes.get(next.id));
        }));
        return true;
    }

    /**
     * the column of each item: the length of the longest path of connections leading to it, a loop stops after one pass per item
     */
    private getItemColumns(): Map<string, number> {
        const columns = new Map<string, number>(this.items.map(item => [item.id, 0]));

        for (let pass = 0; pass < this.items.length; pass++) {
            let isChanged = false;
            this.items.forEach(item => (item.nextItems ?? []).forEach(next => {
                if (!columns.has(next.id) || columns.get(next.id) > columns.get(item.id)) return;
                columns.set(next.id, columns.get(item.id) + 1);
                isChanged = true;
            }));
            if (!isChanged) break;
        }
        return columns;
    }

    /**
     * creates the shape of an item at a position, linked to the item and labeled with its name; an item without a bpmn type is drawn as task
     * @param item
     * @param position the center of the shape
     */
    private createItemShape(item: DiagramItemI, position: {x: number, y: number}): BpmnElementI {
        const [type, eventDefinitionType] = (item.type?.startsWith('bpmn:') ? item.type : 'bpmn:Task').split('::');
        const shape = this.createShape({type, eventDefinitionType}, position);
        const modeling = this.bpmnJS.get('modeling');
        modeling.updateProperties(shape, {taskId: item.id});
        modeling.updateLabel(shape, item.name);
        return shape;
    }

    /**
     * creates a shape at a position on the process
     * @param attrs the bpmn type and event definition of the shape, for a sub process whether it is drawn expanded
     * @param position the center of the shape
     */
    private createShape(attrs: {type: string, eventDefinitionType?: string, isExpanded?: boolean}, position: {x: number, y: number}): BpmnElementI {
        const shape = this.bpmnJS.get('elementFactory').createShape(attrs);
        return this.bpmnJS.get('modeling').createShape(shape, position, this.bpmnJS.get('canvas').getRootElement());
    }

    /**
     * aligns the elements that stand for records with the records: removes those of records that are gone, those drawn as another
     * element or at another position by an older version and events named like a record, updates their labels, adds the missing
     * ones and arranges them in their groups, true if the diagram changed
     */
    private syncReferenceElements(): boolean {
        if (!this.referenceElements) return false;

        const modeling = this.bpmnJS.get('modeling');
        const wanted = new Map<string, DiagramReferenceElementI>(this.referenceElements.map(record => [this.getReferenceKey(record.type, record.position, record.referenceId), record]));
        let isChanged = this.removeEventsNamedLikeRecords();

        this.getReferenceShapes().forEach(element => {
            const attrs = element.businessObject.$attrs;
            const key = this.getReferenceKey(element.type, attrs.referencePosition, attrs.referenceId);
            const record = wanted.get(key);
            if (!record) {
                modeling.removeElements([element]);
                isChanged = true;
            } else if (element.businessObject.name != record.label) {
                modeling.updateLabel(element, record.label);
                isChanged = true;
            }
            wanted.delete(key);
        });

        const missing = Array.from(wanted.values());
        missing.forEach(record => this.addReferenceElement(record));
        if (!isChanged && missing.length == 0) return false;

        this.arrangeReferenceGroups();
        return true;
    }

    /**
     * the key an element of a record is matched by: its bpmn type, its position and the record
     * @param type
     * @param position
     * @param referenceId
     */
    private getReferenceKey(type: string, position: DiagramReferencePositionT | undefined, referenceId: string): string {
        return type + ':' + (position ?? '') + ':' + referenceId;
    }

    /**
     * removes the start and end events that are neither items nor linked to a record but named like a record, e.g. drawn by hand
     * or left from an older version, true if one was removed
     */
    private removeEventsNamedLikeRecords(): boolean {
        const labels = new Set<string>(this.referenceElements.map(record => record.label));
        const events = this.getShapes().filter(element => ['bpmn:StartEvent', 'bpmn:EndEvent'].includes(element.type) && !element.businessObject.$attrs.referenceId
            && !this.isItemShape(element) && labels.has(element.businessObject.name));
        if (events.length > 0) this.bpmnJS.get('modeling').removeElements(events);
        return events.length > 0;
    }

    /**
     * adds the element of a record below the others of its position, its group places it
     * @param record
     */
    private addReferenceElement(record: DiagramReferenceElementI): void {
        const element = this.createReferenceShape(record.type, record.position);
        this.setElementReference(element, record, record.position);
    }

    /**
     * creates a collapsed element of the given type for a record below the other elements of the position without asking for its
     * record, so its group stacks it last
     * @param type
     * @param position
     */
    private createReferenceShape(type: string, position: DiagramReferencePositionT): BpmnElementI {
        const elements = this.getReferenceShapes().filter(shape => shape.businessObject.$attrs.referencePosition == position);
        const center = elements.length > 0 ? {x: elements[0].x + elements[0].width / 2, y: Math.max(...elements.map(shape => shape.y + shape.height)) + 100} : {x: 150, y: 150};
        this.isDrawingReferenceShape = true;
        const element = this.createShape({type, isExpanded: false}, center);
        this.isDrawingReferenceShape = false;
        return element;
    }

    /**
     * stacks the elements of records in their groups: those before the diagram left of all other shapes, those after it right of them
     */
    private arrangeReferenceGroups(): void {
        const content = this.getShapes().filter(shape => !shape.businessObject?.$attrs?.referenceId && !shape.businessObject?.$attrs?.referenceGroup);
        (['before', 'after'] as DiagramReferencePositionT[]).forEach(position => this.arrangeReferenceGroup(position, content));
    }

    /**
     * stacks the elements of records of a position in their group next to the content, creates the group when it is missing and
     * removes it when the position has no elements
     * @param position
     * @param content the shapes the group is placed next to
     */
    private arrangeReferenceGroup(position: DiagramReferencePositionT, content: BpmnElementI[]): void {
        const modeling = this.bpmnJS.get('modeling');
        const elements = this.getReferenceShapes().filter(shape => shape.businessObject.$attrs.referencePosition == position).sort((one, other) => one.y - other.y);
        const group = this.getShapes().find(shape => shape.businessObject?.$attrs?.referenceGroup == position);

        if (elements.length == 0) {
            if (group) modeling.removeElements([group]);
            return;
        }

        const bounds = this.getReferenceGroupBounds(position, content, elements);
        if (group) {
            modeling.resizeShape(group, bounds);
        } else {
            this.createReferenceGroup(position, bounds);
        }

        let top = bounds.y + 40;
        elements.forEach(element => {
            modeling.moveShape(element, {x: bounds.x + (bounds.width - element.width) / 2 - element.x, y: top - element.y});
            top += element.height + 40;
        });
    }

    /**
     * the bounds of the group of a position: left (or right) of the content with a gap, vertically centered on it, as high as its stacked elements
     * @param position
     * @param content
     * @param elements
     */
    private getReferenceGroupBounds(position: DiagramReferencePositionT, content: BpmnElementI[], elements: BpmnElementI[]): {x: number, y: number, width: number, height: number} {
        const left = content.length > 0 ? Math.min(...content.map(shape => shape.x)) : 250;
        const right = content.length > 0 ? Math.max(...content.map(shape => shape.x + shape.width)) : 250;
        const middle = content.length > 0 ? (Math.min(...content.map(shape => shape.y)) + Math.max(...content.map(shape => shape.y + shape.height))) / 2 : 150;
        const width = Math.max(...elements.map(element => element.width)) + 100;
        const height = elements.reduce((sum, element) => sum + element.height + 40, 40);
        return {x: position == 'before' ? left - 80 - width : right + 80, y: middle - height / 2, width, height};
    }

    /**
     * creates the group of a position named as the host wants it
     * @param position
     * @param bounds
     */
    private createReferenceGroup(position: DiagramReferencePositionT, bounds: {x: number, y: number, width: number, height: number}): void {
        const modeling = this.bpmnJS.get('modeling');
        const shape = this.bpmnJS.get('elementFactory').createShape({type: 'bpmn:Group', width: bounds.width, height: bounds.height});
        this.isDrawingReferenceShape = true;
        const group = modeling.createShape(shape, {x: bounds.x + bounds.width / 2, y: bounds.y + bounds.height / 2}, this.bpmnJS.get('canvas').getRootElement());
        this.isDrawingReferenceShape = false;
        modeling.updateProperties(group, {referenceGroup: position});
        const name = this.host?.referenceGroupNames[position];
        if (name) modeling.updateLabel(group, name);
    }

    /**
     * the shapes of the diagram without labels, connections and the root element of the process
     */
    private getShapes(): BpmnElementI[] {
        return this.bpmnJS.get('elementRegistry').filter((element: BpmnElementI) => element.type != 'label' && !element.waypoints && !!element.parent);
    }

    /**
     * the shapes that stand for a record
     */
    private getReferenceShapes(): BpmnElementI[] {
        return this.getShapes().filter(element => !!element.businessObject?.$attrs?.referenceId);
    }

    /**
     * true if the shape shows an item of the diagram
     * @param element
     */
    private isItemShape(element: BpmnElementI): boolean {
        return this.items.some(item => item.id == element.businessObject?.$attrs?.taskId);
    }

    /**
     * the shapes of the items in the diagram
     */
    private getItemShapes(): BpmnElementI[] {
        return this.getShapes().filter(element => this.isItemShape(element));
    }

    /**
     * attach the diagram to its container and listen to its events
     */
    public activate() {
        this.listenToShapeChange();
    }

    /**
     * detach the diagram from the dom and remove all listeners
     */
    public deactivate() {
        this.removeAllListeners();
    }

    /**
     * set the item related to the diagram element to delete and emit
     */
    public handleDeleteDiagramElement(element: BpmnElementI) {

        const item = this.items.find(i => element.businessObject.$attrs.taskId == i.id);

        if (!item) return;

        this.latestDeletedItemId.set(item.id);
    }

    /**
     * initialize the diagram content
     * @private
     */
    private createDiagram(xml: string): Promise<any> {

        if (!xml) {
            return this.bpmnJS.createDiagram().then(() =>
                this.bpmnJS.get('modeling').removeElements([
                    this.bpmnJS.get('elementRegistry').get('StartEvent_1')
                ]));
        } else {
            xml = (xml as any).replaceAll('\n', '');
            return this.bpmnJS.importXML(xml);
        }
    }

    /**
     * listen to shape change
     * @private
     */
    private listenToShapeChange() {

        this.removeAllListeners();

        // listen to the create-start event of all the custom tasks and set the current id to be saved as element attribute
        if (this.hasCustomTypes) {
            this.types.forEach(type =>
                this.listenToDiagramEvent(type.id, () =>
                    this.currentAddingTypeId = type.id
                )
            );
        }

        this.listenToDiagramEvent('commandStack.shape.create.postExecute', (event: BpmnEventI) => {
            this.handleAddDiagramElement(event.context.shape);
            this.saveDiagramData();
        });

        this.listenToDiagramEvent('commandStack.shape.replace.preExecute', (event: BpmnEventI) => {
            this.handleBeforeDiagramElementTypeChange(event);
        });

        this.listenToDiagramEvent('commandStack.shape.replace.postExecute', (event: BpmnEventI) => {
            this.handleAfterDiagramElementTypeChange(event);
            this.saveDiagramData();
        });

        this.listenToDiagramEvent('commandStack.element.updateLabel.postExecute', (event: BpmnEventI) => {
            this.updateItemDisplayLabels(event);
            this.saveDiagramData();
        });

        this.listenToDiagramEvent('shape.color.changed', () => {
            this.saveDiagramData();
        });

        this.listenToDiagramEvent('shape.removed', (event: BpmnEventI) => {
            // delay emitting the change to ensure the changes are detected for bulk delete action
            asapScheduler.schedule(() =>
                this.handleDeleteDiagramElement(event.element), 5
            );
            this.saveDiagramData();
        });

        this.listenToDiagramEvent('connection.changed', (event: BpmnEventI) => {
            this.handleChangeDiagramConnection(event.element);
            this.saveDiagramData();
        });

        this.listenToDiagramEvent('connection.removed', (event: BpmnEventI) => {
            this.handleDeleteDiagramConnection(event.element);
            this.saveDiagramData();
        });

        // edit.task event is a custom event fired in SpiceContextPad class
        this.listenToDiagramEvent('edit.task', (_, element) => this.editElement(element));

        this.listenToDiagramEvent('drag.ended', () =>
            this.saveDiagramData()
        );
    }

    /**
     * lets the user select the record of an element of a record or edit the item of an element; a plain element has nothing to edit
     * @param element
     */
    private editElement(element: BpmnElementI): void {
        if (this.isReferenceElement(element)) {
            this.requestElementReference(element);
            return;
        }
        if (this.host?.isPlainElementType(element.type) || !this.isItemShape(element)) return;

        this.openEditModal(element.businessObject.$attrs.taskId).subscribe(action => {
            if (action != 'save') return;
            this.updateItemData(element.businessObject.$attrs.taskId);
            this.updateDiagramElementLabel(element, this.model.getField('name'));
            this.saveDiagramData();
        });
    }

    /**
     * open edit modal
     * @param itemId
     */
    public openEditModal(itemId: string) {
        this.setCurrentEditingModel(itemId);
        const componentsetId = this.metadata.getComponentConfig('SpiceDiagram').editComponentset;
        return this.model.edit(false, componentsetId);
    }

    /**
     * takes the values saved in the edit modal into the item, so saving the diagram keeps them
     * @param itemId
     */
    private updateItemData(itemId: string): void {
        const item = this.items.find(entry => entry.id == itemId);
        if (item) item.data = {...item.data, ...this.model.utils.spiceModel2backend(this.module, this.model.data)};
    }

    /**
     * set the current editing model to be used in the edit modal
     * @param id
     * @private
     */
    private setCurrentEditingModel(id: string) {
        this.model.reset();
        this.model.module = this.module;
        this.model.id = id;
        this.model.setData(this.items.find(i => i.id == id).data);
    }

    /**
     * true if the element is of a type that links to a record instead of being an item; an expanded sub process never does
     * @param element
     */
    private isReferenceElement(element: BpmnElementI): boolean {
        return !!this.host?.isReferenceElementType(element.type) && element.businessObject?.di?.isExpanded !== true;
    }

    /**
     * lets the user select the record of an element added by hand; an element added by the generative AI keeps its id for the connections and links to no record
     * @param element
     */
    private handleAddReferenceElement(element: BpmnElementI): void {
        if (!this.currentAddingItem) {
            this.requestElementReference(element);
            return;
        }
        this.bpmnJS.get('modeling').updateProperties(element, {taskId: this.currentAddingItem.id});
        this.updateDiagramElementLabel(element, this.currentAddingItem.name);
    }

    /**
     * asks the host to select the record an element links to, with the position of an element that already links to one
     * @param element
     */
    private requestElementReference(element: BpmnElementI): void {
        const attrs = element.businessObject.$attrs;
        this.host?.requestElementReference({elementId: element.id, type: element.type, referenceId: attrs.referenceId ?? null, position: attrs.referenceId ? attrs.referencePosition ?? null : null});
    }

    /**
     * links an element to the first record and draws one more element for each further record, arranges them in the group of the
     * position and saves the diagram; records already drawn at the position are skipped, a new element left without a record is removed
     * @param elementId
     * @param references
     * @param position
     */
    public linkElementReferences(elementId: string, references: DiagramReferenceI[], position: DiagramReferencePositionT): void {
        const element: BpmnElementI = this.bpmnJS?.get('elementRegistry').get(elementId);
        if (!element) return;

        const drawnIds = new Set<string>(this.getReferenceShapes().filter(shape => shape.id != element.id && shape.businessObject.$attrs.referencePosition == position)
            .map(shape => shape.businessObject.$attrs.referenceId));
        const [first, ...others] = references.filter(reference => !drawnIds.has(reference.referenceId));

        if (first) {
            this.setElementReference(element, first, position);
            others.forEach(reference => this.setElementReference(this.createReferenceShape(element.type, position), reference, position));
        } else if (!element.businessObject.$attrs.referenceId) {
            this.bpmnJS.get('modeling').removeElements([element]);
        }

        this.arrangeReferenceGroups();
        this.saveDiagramData();
    }

    /**
     * links an element to a record at a position and shows the label of the record on it
     * @param element
     * @param reference
     * @param position
     */
    private setElementReference(element: BpmnElementI, reference: DiagramReferenceI, position: DiagramReferencePositionT): void {
        this.bpmnJS.get('modeling').updateProperties(element, {referenceModule: reference.referenceModule, referenceId: reference.referenceId, referencePosition: position});
        this.updateDiagramElementLabel(element, reference.label);
    }

    /**
     * generate new item
     * @private
     * @param bpmnTypeOrId
     */
    private generateNewItem(bpmnTypeOrId: string): DiagramItemI {
        this.model.reset();
        this.model.module = this.module;

        if (this.currentAddingItem) {
            this.model.id = this.currentAddingItem.id;
        }

        this.model.initialize();

        this.model.setFields({
            name: this.currentAddingItem?.name ?? 'new item ' + (this.items.length + 1),
            description: this.currentAddingItem?.description
        });

        const data = this.model.data;

        return {
            id: this.model.id,
            name: this.model.getField('name'),
            type: bpmnTypeOrId,
            nextItems: [],
            data: data
        };
    }

    /**
     * extract the element type and append the subtype too
     * @param element
     * @private
     */
    private getElementType(element: BpmnElementI): string {
        if (element.businessObject.eventDefinitions?.length == 1) {
            return element.type += '::' + element.businessObject.eventDefinitions[0].$type;
        } else {
            return element.type;
        }
    }

    /**
     * handle the diagram element add
     * @private
     */
    private handleAddDiagramElement(element: BpmnElementI) {

        if (this.isChangingItemTypeId || this.isDrawingReferenceShape) return;

        if (this.isReferenceElement(element)) {
            this.handleAddReferenceElement(element);
            return;
        }

        const isItem = !['bpmn:Participant', 'label', 'bpmn:Group', 'bpmn:Lane', 'bpmn:TextAnnotation', 'bpmn:SubProcess'].includes(element.type);
        if (!isItem || this.host?.isPlainElementType(element.type)) return;

        const bpmnTypeOrId = this.hasCustomTypes ? this.currentAddingTypeId : this.getElementType(element);
        const newItem = this.generateNewItem(bpmnTypeOrId);

        const modeling = this.bpmnJS.get('modeling');

        this.items = [...this.items, newItem];

        const attributes: any = {taskId: newItem.id};

        // for custom types set the type attributes on the element
        if (this.hasCustomTypes) {
            const typeObject = this.types.find(t => t.id == this.currentAddingTypeId);
            attributes.icon = typeObject.icon;
            attributes.taskType = typeObject.type;
        }

        modeling.updateProperties(element, attributes);

        this.updateDiagramElementLabel(element, newItem.name);

        this.bpmnJS.get('canvas').zoom('fit-viewport');
        this.latestCreatedItem.set(newItem);

    }

    /**
     * only if no custom types are used and the shape is not changed into an element of a record adjust the item type and emit
     * the bpmn type change triggers the 'create' and 'delete' events
     * to prevent creating a new item on type change; the id reference to the item on the old shape is removed
     * @param event
     * @private
     */
    private handleBeforeDiagramElementTypeChange(event: BpmnEventI) {

        // a shape changed into an element of a record is no item anymore: its item goes with the old shape and the new one asks for its record
        if (this.hasCustomTypes || (this.host?.isReferenceElementType(event.context.newData.type) && event.context.newData.isExpanded !== true)) return;

        // to prevent deleting an item on type change, remove the id reference from the old shape
        const oldItem = this.items.find(item => item.id == event.context.oldShape.businessObject.$attrs.taskId);
        if (!oldItem) return;

        const modeling = this.bpmnJS.get('modeling');
        modeling.updateProperties(event.context.oldShape, {taskId: null, replacedShapeRefId: oldItem.id});

        this.isChangingItemTypeId = oldItem.id;

        // update the existing item type from the new shape and emit the change
        oldItem.type = event.context.newData.type;

        if (event.context.newData.eventDefinitionType) {
            oldItem.type += '::' + event.context.newData.eventDefinitionType;
        }

        this.latestItemChange.set({
            id: oldItem.id,
            type: oldItem.type,
            name: oldItem.name
        });
    }

    /**
     * after changing the type of the diagram element, set the reference id on the newly created shape
     * and reset the isChangingItemTypeId value
     * @param event
     * @private
     */
    private handleAfterDiagramElementTypeChange(event: BpmnEventI) {

        const modeling = this.bpmnJS.get('modeling');
        modeling.updateProperties(event.context.newShape, {taskId: this.isChangingItemTypeId});

        this.isChangingItemTypeId = undefined;
    }

    /**
     * update diagram element label
     * @private
     */
    private updateDiagramElementLabel(element: BpmnElementI, label: string) {

        const modeling = this.bpmnJS.get('modeling');
        modeling.updateLabel(element, label);
    }

    /**
     * update the task name from the diagram shape label
     * @param event
     * @private
     */
    private updateItemDisplayLabels(event: BpmnEventI) {

        if (!event.context.newLabel) return;

        const isConnection = event.context.element.businessObject.$type == 'bpmn:SequenceFlow';

        if (isConnection) {

            const sourceItem = this.items.find(t => t.id == event.context.element.businessObject.sourceRef.$attrs.taskId);
            const nextId = event.context.element.businessObject.targetRef.$attrs.taskId;
            const nextItem = this.getItemNextItems(sourceItem).find(entry => entry.id == nextId);

            if (nextItem) {
                nextItem.name = event.context.newLabel;
            }

        } else {
            const item = this.items.find(t => t.id == event.context.element.businessObject.$attrs.taskId);
            if (!item) return;
            item.name = event.context.newLabel;

            // emit the name change only for the item. Connection name change emit is not supported
            this.latestItemChange.set({
                id: item.id,
                type: item.type,
                name: item.name
            });
        }
    }

    /**
     * set temporary the source item id and connect the items
     * @param sequenceFlow
     * @private
     */
    private handleChangeDiagramConnection(sequenceFlow: BpmnElementI) {

        if (sequenceFlow.target.type == 'bpmn:TextAnnotation') return;

        const targetItem = this.items.find(t => t.id == sequenceFlow.target.businessObject.$attrs.taskId);
        if (!targetItem) return;

        this.connectItems(sequenceFlow.source.businessObject.$attrs.taskId, targetItem);
    }

    /**
     * delete an item connection to a next item
     * @param item
     * @param nextItemId
     * @private
     */
    private deleteItemNextItem(item: DiagramItemI, nextItemId: string) {
        item.nextItems = item.nextItems.filter(entry => entry.id != nextItemId);
        this.latestLinkChange.set({
            fromId: item.id,
            nextId: nextItemId,
            action: 'delete'
        });
    }

    /**
     * remove the connection in tasks
     * @param sequenceFlow
     * @private
     */
    private handleDeleteDiagramConnection(sequenceFlow: BpmnElementI) {

        const sourceAttrs = sequenceFlow.source.businessObject.$attrs;
        const targetAttrs = sequenceFlow.target.businessObject.$attrs;

        const sourceItem = this.items.find(t => t.id == (sourceAttrs.taskId ?? sourceAttrs.replacedShapeRefId));
        const targetItem = this.items.find(t => t.id == (targetAttrs.taskId ?? targetAttrs.replacedShapeRefId));

        if (!sourceItem || !targetItem) return;

        this.deleteItemNextItem(sourceItem, targetItem.id);
    }

    /**
     * listen to diagram event and register in
     * @param event
     * @param fn
     * @private
     */
    private listenToDiagramEvent(event, fn) {
        const eventBus = this.bpmnJS.get('eventBus');
        eventBus.on(event, fn);
        this.diagramListeners.push({event, listener: fn});
    }

    /**
     * remove all diagram listeners
     * @private
     */
    private removeAllListeners() {
        const eventBus = this.bpmnJS.get('eventBus');

        this.diagramListeners.forEach(e => eventBus.off(e.event, e.listener));
        this.diagramListeners = [];
    }

    /**
     * assign next item from diagram
     * @private
     * @param sourceId
     * @param targetItem
     */
    private connectItems(sourceId: string, targetItem: any) {

        this.items.some(item => {
            if (sourceId == item.id) {

                if (this.getItemNextItems(item).some(t => t.id == targetItem.id)) {
                    return;
                }
                this.appendItemNextItem(item, targetItem);

                return true;
            }
        });
    }

    /**
     * get item next items
     * @param item
     * @param nextItem
     */
    public appendItemNextItem(item: DiagramItemI, nextItem: DiagramNextItemI) {

        if (!Array.isArray(item.nextItems)) {
            item.nextItems = [];
        }

        const nextItemObject: DiagramNextItemI = {id: nextItem.id, name: nextItem.name};

        item.nextItems.push(nextItemObject);

        this.latestLinkChange.set({
            fromId: item.id,
            nextId: nextItem.id,
            action: 'change'
        });
    }

    /**
     * connect diagram elements
     * @param sourceId
     * @param targetId
     */
    public connectDiagramElements(sourceId: string, targetId: string) {

        const elements = this.bpmnJS.get('elementRegistry');
        const source = elements.find(e => e.businessObject.$attrs.taskId == sourceId);
        const target = elements.find(e => e.businessObject.$attrs.taskId == targetId);

        const modeling = this.bpmnJS.get('modeling');

        modeling.connect(source, target);
    }

    /**
     * create a diagram item and append it
     * @param item
     * @param parentId
     */
    public createAndAppendDiagramElement(item: {name: string, id: string, tasktype: string}, parentId?: string) {

        this.currentAddingItem = item;
        const element = this.createDiagramElement(item.tasktype);

        // item is appended to the parent element
        if (parentId) {
            const source = this.bpmnJS.get('elementRegistry').find(e => e.businessObject.$attrs.taskId == parentId);
            const autoPlace = this.bpmnJS.get('autoPlace');
            autoPlace.append(source, element);
        } else { // first element is appended to the process

            const elementRegistry = this.bpmnJS.get('elementRegistry');
            const modeling = this.bpmnJS.get('modeling');

            const process = elementRegistry.get('Process_1');

            const tap = 150;

            modeling.createElements(element, {x: tap, y: tap}, process);
        }

        this.currentAddingItem = undefined;
    }

    /**
     * create diagram element from task
     * @private
     */
    private createDiagramElement(tasktype?: string): BpmnElementI {

        const elementFactory = this.bpmnJS.get('elementFactory');

        const type = {
            bpmnType: tasktype ? `bpmn:${tasktype}` : 'bpmn:Task',
            eventDefinitionType: undefined
        };

        return elementFactory.createShape({
            type: type.bpmnType,
            eventDefinitionType: type.eventDefinitionType
        });
    }

}

/**
 * connects a diagram editor with the component around it: the component provides it to zoom the editor, to decide which element types link to a record instead of being items and to select those records; the editor registers with it
 */
@Injectable()
export class SpiceDiagramHostService {

    /**
     * the element types that link to a record instead of being items, set by the component around the diagram
     */
    public referenceElementTypes: string[] = [];

    /**
     * the names of the groups the elements of records are arranged in, per position, set by the component around the diagram
     */
    public referenceGroupNames: Partial<Record<DiagramReferencePositionT, string>> = {};

    /**
     * the element types drawn without an item and without anything to edit, e.g. the start and end events of a process, set by the component around the diagram
     */
    public plainElementTypes: string[] = [];

    /**
     * emits when an element that links to a record is added by hand or its record shall be changed, the component around the diagram answers with linkElementReferences
     */
    public referenceElementRequest$ = new Subject<DiagramReferenceElementRequestI>();

    /**
     * the registered diagram editor
     */
    private editor: DiagramHostEditorI | undefined;

    /**
     * registers a diagram editor
     * @param editor
     */
    public register(editor: DiagramHostEditorI): void {
        this.editor = editor;
    }

    /**
     * removes a diagram editor when the editor is destroyed
     * @param editor
     */
    public unregister(editor: DiagramHostEditorI): void {
        if (this.editor == editor) this.editor = undefined;
    }

    /**
     * true if elements of the type link to a record instead of being items
     * @param type
     */
    public isReferenceElementType(type: string): boolean {
        return this.referenceElementTypes.includes(type);
    }

    /**
     * true if elements of the type are drawn without an item
     * @param type
     */
    public isPlainElementType(type: string): boolean {
        return this.plainElementTypes.includes(type);
    }

    /**
     * passes the request of the editor to link an element to a record on to the component around the diagram
     * @param request
     */
    public requestElementReference(request: DiagramReferenceElementRequestI): void {
        this.referenceElementRequest$.next(request);
    }

    /**
     * links an element of the registered editor to the first record and draws one more element for each further record, all at the position
     * @param elementId
     * @param references
     * @param position
     */
    public linkElementReferences(elementId: string, references: DiagramReferenceI[], position: DiagramReferencePositionT): void {
        this.editor?.linkElementReferences(elementId, references, position);
    }

    /**
     * zooms the diagram editor by a factor around the center of its viewport, nothing happens without an editor
     * @param factor
     */
    public zoomBy(factor: number): void {
        if (!this.editor) return;
        this.editor.canvas.zoom(this.editor.canvas.zoom() * factor, 'auto');
    }

    /**
     * fits the whole diagram into the viewport of the editor
     */
    public fit(): void {
        this.editor?.canvas.zoom('fit-viewport');
    }
}
