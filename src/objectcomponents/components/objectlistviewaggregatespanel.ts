/**
 * @module ObjectComponents
 */
import {ChangeDetectionStrategy, Component, inject, input} from '@angular/core';
import {metadata} from '../../services/metadata.service';
import {modellist} from '../../services/modellist.service';

/**
 * renders a panel with the actual aggregates retrieved for the current search, as overlay or pinned beside the list, or embedded in a page without pin
 */
@Component({
    selector: 'object-listview-aggregates-panel',
    templateUrl: '../templates/objectlistviewaggregatespanel.html',
    host: {
        '[class.slds-is-fixed]': '!embedded() && !modellist.aggregatesPinned'
    },
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class ObjectListViewAggregatesPanel {

    /**
     * renders the panel in place with the width of its container and without the pin button
     */
    public embedded = input<boolean>(false);

    /**
     * the metadata service, to check the tagging of the module
     */
    public metadata = inject(metadata);

    /**
     * the list the aggregates belong to
     */
    public modellist = inject(modellist);

    /**
     * a getter for the aggregates
     */
    get aggregates() {
        return this.modellist.moduleAggregates;
    }

    /**
     * returns true if the aggregtaes have a tag element
     */
    get hasTags(): boolean {
        return this.metadata.checkTagging(this.modellist.module);
    }

    /**
     * reset all aggregate filters
     */
    public clearAggregates() {
        this.modellist.removeAllAggregates(true);
        this.modellist.reLoadList();
    }

    /**
     * pins the aggregates beside the list or releases them, remembered for the module in the user preferences
     */
    public togglePinned(): void {
        this.modellist.setAggregatesPinned(!this.modellist.aggregatesPinned);
    }
}
