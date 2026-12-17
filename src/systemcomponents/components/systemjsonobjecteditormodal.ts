/**
 * @module SystemComponents
 */
import {Component, ComponentRef, inject, Injector, output, signal, WritableSignal} from '@angular/core';
import {switchMap, take} from 'rxjs/operators';
import {SystemJsonObject} from './systemjsonobject';
import {SystemRichTextSourceModal} from './systemrichtextsourcemodal';
import {ObjectJsonSchemaDefinitionI} from '../../services/interfaces.service';
import {modal} from '../../services/modal.service';
import {toast} from '../../services/toast.service';
import {language} from '../../services/language.service';

/**
 * modal to edit or only display a json object with the inputs its json schema describes, filled by hand or from pasted json, handing the object back as json string when confirmed with all required properties filled in
 */
@Component({
    selector: 'system-json-object-editor-modal',
    templateUrl: '../templates/systemjsonobjecteditormodal.html',
    standalone: false
})
export class SystemJsonObjectEditorModal {

    /**
     * emits the edited object as indented json string when the modal is confirmed
     */
    public response = output<string>();

    /**
     * the reference of the modal, set by the modal service
     */
    public self: ComponentRef<this>;

    /**
     * the json schema the inputs are rendered from, set by the opener
     */
    public schema: WritableSignal<ObjectJsonSchemaDefinitionI> = signal<ObjectJsonSchemaDefinitionI>({type: 'object', properties: {}});

    /**
     * the object being edited
     */
    public value: WritableSignal<{[property: string]: unknown}> = signal<{[property: string]: unknown}>({});

    /**
     * whether the empty required properties are marked, set after a confirm with missing properties
     */
    public showRequiredErrors: WritableSignal<boolean> = signal<boolean>(false);

    /**
     * whether the object is only displayed, the inputs are disabled and the modal can only be closed
     */
    public isReadOnly: WritableSignal<boolean> = signal<boolean>(false);

    /**
     * opens the json source editor to paste json into
     */
    private modal = inject(modal);

    /**
     * the injector the source editor is opened with
     */
    private injector = inject(Injector);

    /**
     * reports pasted json that is no valid json object
     */
    private toast = inject(toast);

    /**
     * translates the message of invalid pasted json
     */
    private language = inject(language);

    /**
     * the json object merged into a base object, nested objects merged as well and the pasted values winning
     * @param base
     * @param patch
     */
    private static mergeObjects(base: unknown, patch: {[property: string]: unknown}): {[property: string]: unknown} {
        const merged: {[property: string]: unknown} = SystemJsonObjectEditorModal.isPlainObject(base) ? {...base} : {};

        for (const [property, patchValue] of Object.entries(patch)) {
            merged[property] = SystemJsonObjectEditorModal.isPlainObject(patchValue) ? SystemJsonObjectEditorModal.mergeObjects(merged[property], patchValue) : patchValue;
        }

        return merged;
    }

    /**
     * whether a value is a json object, not a list or a primitive
     * @param value
     */
    private static isPlainObject(value: unknown): value is {[property: string]: unknown} {
        return !!value && typeof value == 'object' && !Array.isArray(value);
    }

    /**
     * sets the object to edit from its json string, an empty object when it is no valid json object
     * @param json
     */
    public setValueFromJson(json: string): void {
        try {
            const parsed: unknown = JSON.parse(json || '{}');
            this.value.set(parsed && typeof parsed === 'object' && !Array.isArray(parsed) ? parsed as {[property: string]: unknown} : {});
        } catch {
            this.value.set({});
        }
    }

    /**
     * opens the json source editor and fills the inputs from the json entered there
     */
    public openPasteModal(): void {
        this.modal.openStaticModal(SystemRichTextSourceModal, true, this.injector).pipe(
            switchMap(componentRef => {
                componentRef.instance.codeLanguage = 'json';
                componentRef.instance.showPreview = false;
                componentRef.instance.sourceCode = '';
                return componentRef.instance.sourceCode$;
            }),
            take(1)
        ).subscribe(json => this.fillFromJson(json));
    }

    /**
     * merges a json object into the edited object, into the one object property it belongs to when none of its keys is a top level property, e.g. a service account file into class_config; reports invalid json
     * @param json
     */
    public fillFromJson(json: string): void {
        let parsed: unknown;
        try {
            parsed = JSON.parse(json);
        } catch {
            parsed = undefined;
        }

        if (!SystemJsonObjectEditorModal.isPlainObject(parsed)) {
            this.toast.sendToast(this.language.getLabel('MSG_INVALID_JSON'), 'error');
            return;
        }

        const target = this.findFillTarget(Object.keys(parsed));
        this.value.update(current => target ? {...current, [target]: SystemJsonObjectEditorModal.mergeObjects(current[target], parsed)} : SystemJsonObjectEditorModal.mergeObjects(current, parsed));
    }

    /**
     * the object property of the schema pasted keys belong to, undefined when one of them is a top level property or no single object property holds them
     * @param keys
     */
    private findFillTarget(keys: string[]): string | undefined {
        const properties = this.schema().properties ?? {};
        if (keys.some(key => key in properties)) return undefined;

        const candidates = Object.entries(properties).filter(([, definition]) =>
            definition.type == 'object' && SystemJsonObjectEditorModal.isPlainObject(definition.properties) && keys.some(key => key in (definition.properties as object))
        );

        return candidates.length == 1 ? candidates[0][0] : undefined;
    }

    /**
     * hands the object back and closes the modal, only marks the missing properties while a required one is empty
     */
    public confirm(): void {
        if (SystemJsonObject.findMissingRequired(this.schema(), this.value()).length > 0) {
            this.showRequiredErrors.set(true);
            return;
        }

        this.response.emit(JSON.stringify(this.value(), null, 2));
        this.close();
    }

    /**
     * closes the modal without handing the object back
     */
    public close(): void {
        this.self.destroy();
    }
}
