/**
 * @module ObjectComponents
 */
import {Component, computed, inject, input} from '@angular/core';
import {model} from '../../services/model.service';
import {metadata} from '../../services/metadata.service';
import {language} from '../../services/language.service';
import {navigationtab} from '../../services/navigationtab.service';
import {ObjectRecordPanelConfigI} from '../interfaces/objectcomponents.interfaces';

/**
 * compact panel of the record in the model: a header with the module icon, the header fieldset opening the record and the actionset, and the componentset as body; falls back to the record view header and the record details of the module
 */
@Component({
    selector: 'object-record-panel',
    templateUrl: '../templates/objectrecordpanel.html',
    standalone: false
})
export class ObjectRecordPanel {

    /**
     * the header fieldset, the actionset and the componentset of the panel
     */
    public componentconfig = input<ObjectRecordPanelConfigI>({});

    /**
     * shows a spinner instead of the body while the record loads
     */
    public isLoading = input<boolean>(false);

    /**
     * the record shown in the panel
     */
    public model = inject(model);

    /**
     * the metadata service
     */
    private metadata = inject(metadata);

    /**
     * the language service
     */
    private language = inject(language);

    /**
     * the tab the panel is shown in, the record opens in a subtab of it
     */
    private navigationtab = inject(navigationtab, {optional: true});

    /**
     * the header fieldset, the actionset and the componentset, each from the component config, else from the record view header and the record details of the module
     */
    public config = computed<ObjectRecordPanelConfigI>(() => {
        const config = this.componentconfig() ?? {};
        const pageHeader = this.metadata.getComponentConfig('ObjectPageHeader', this.model.module) ?? {};
        return {
            headerfieldset: config.headerfieldset || pageHeader.fieldset || '',
            actionset: config.actionset || pageHeader.actionset || '',
            componentset: config.componentset || this.metadata.getComponentConfig('ObjectRecordDetails', this.model.module)?.componentset || ''
        };
    });

    /**
     * the singular name of the module, the title of the header link
     */
    public moduleName = computed<string>(() => {
        this.componentconfig();
        return this.language.getModuleName(this.model.module, true);
    });

    /**
     * opens the record in a subtab
     */
    public openRecord(): void {
        this.model.goDetail(this.navigationtab?.tabid);
    }
}
