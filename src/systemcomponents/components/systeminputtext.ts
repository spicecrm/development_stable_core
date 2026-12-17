/**
 * @module WorkbenchModule
 */
import {
  booleanAttribute, ChangeDetectorRef, Component, ElementRef, EventEmitter, forwardRef, HostBinding, HostListener, inject, input, Input, OnDestroy, OnInit, Output, viewChild,
  ChangeDetectionStrategy
} from '@angular/core';
import {modelutilities} from '../../services/modelutilities.service';
import {ControlValueAccessor, NG_VALUE_ACCESSOR} from "@angular/forms";
import {SpeechDictationService} from "../../services/speechdictation.service";
import {SpeechDictationI} from "../../services/interfaces.service";

@Component({
    selector: 'system-input-text',
    templateUrl: '../templates/systeminputtext.html',
    providers: [
        {
            provide: NG_VALUE_ACCESSOR,
            useExisting: forwardRef(() => SystemInputText),
            multi: true
        }
    ],
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class SystemInputText implements ControlValueAccessor, OnInit, OnDestroy {

    /**
     * for the value accessor
     */
    public onChange: (value: string) => void;
    public onTouched: () => void;
    /**
     * display icon on the left side of the input
     */
    public icon = input<string>();

    /**
     * set the attribute to offer dictation with the speech recognition of the browser through a microphone button in the input
     */
    public speechRecognitionEnabled = input<boolean, unknown>(false, {alias: 'system-input-text-speech-recognition-enabled', transform: booleanAttribute});

    // @Output() public blur = new EventEmitter();

    /**
     * the internal value
     * @private
     */
    public _value: string;

    /**
     * optionally set disabled
     * @private
     */
    @Input() public disabled: boolean = false;

    /**
     * the placeholder string
     * @private
     */
    @Input() public placeholder: string;

    /**
     * the max length attribute
     * @private
     */
    @Input() public maxlength: number;

    /**
     * to disable autocomplete set value to off or set a specific value
     *
     * @private
     */
    @Input() public autocomplete: string = 'off';

    /**
     * Enable the clear button.
     */
    @Input() public showClear = false;

    @Input('trim') public set _trimInput( flag: boolean ) {
        this.trimInput = flag ? 'blur' : false;
    }
    public trimInput: 'blur'|boolean = false;


    /**
     * set to true to display the input with an error class
     */
    @Input() public haserror: boolean = false;

    /**
     * a string to break the autocomplete
     *
     * @private
     */
    public autocompletebreaker: string = '';

    /**
     * reference to the native input element, used to move keyboard focus into it imperatively
     */
    private textInput = viewChild<ElementRef>('textInput');

    /**
     * true while a dictation is listening
     */
    public recognizing: boolean = false;

    /**
     * the running dictation, null while none runs
     */
    private dictation: SpeechDictationI | null = null;

    /**
     * dictates into the input
     */
    private speechDictation = inject(SpeechDictationService);

    /**
     * repaints the microphone button when a dictation ends outside a user event
     */
    private cdRef = inject(ChangeDetectorRef);

    constructor( public modelutilities: modelutilities, private elementRef: ElementRef ) { }

    /**
     * focuses the native input element
     */
    public focus(): void {
        this.textInput()?.nativeElement.focus();
    }

    get value() {
        return this._value;
    }

    set value(value) {
        if (value != this._value) {
            this._value = value;
            this.onChange(value);
        }
    }

    /**
     * generate an autocomplete breaker if th evalue shoudl be off
     */
    public ngOnInit() {
        if(this.autocomplete) {
            this.autocompletebreaker = this.autocomplete == 'off' ? this.modelutilities.generateGuid() : this.autocomplete;
        }
    }

    /**
     * Set the function to be called
     * when the control receives a change event.
     *
     * @param fn a function
     */
    public registerOnChange(fn: any): void {
        this.onChange = fn;
    }

    /**
     * Set the function to be called
     * when the control receives a touch event.
     *
     * @param fn a function
     */
    public registerOnTouched(fn: any): void {
        this.onTouched = fn;
    }

    /**
     * Write a new value to the element.
     *
     * @param value value to be executed when there is a change in contenteditable
     */
    public writeValue(value: any): void {
        this._value = value;
    }

    public emitBlur() {
        this.elementRef.nativeElement.dispatchEvent(new Event('blur',{bubbles: true}));
    }

    /**
     * Show the clear button or not.
     */
    public showClearButton() {
        return !this.disabled && this.showClear && this.value;
    }

    /**
     * whether the microphone button is shown: enabled by the attribute and supported by the browser
     */
    get speechRecognitionSupported(): boolean {
        return this.speechRecognitionEnabled() && this.speechDictation.isSupported;
    }

    /**
     * starts the dictation into the input at its caret, or stops a running one
     */
    public toggleSpeechRecognition(): void {
        if (this.recognizing) {
            this.stopSpeechRecognition();
            return;
        }
        const field: HTMLInputElement = this.textInput()?.nativeElement;
        if (this.disabled || !this.speechRecognitionSupported || !field) return;

        this.dictation = this.speechDictation.start(field, this.value, false, {
            onValue: value => {
                this.value = value;
                this.cdRef.detectChanges();
            },
            onEnd: () => {
                this.recognizing = false;
                this.cdRef.detectChanges();
            }
        });
        this.recognizing = !!this.dictation;
        this.focus();
    }

    /**
     * stops a running dictation when the input loses the focus and passes the blur on to the host
     */
    public onInputBlur(): void {
        if (this.recognizing) this.stopSpeechRecognition();
        this.emitBlur();
    }

    /**
     * stops the running dictation; the text recognized so far stays
     */
    private stopSpeechRecognition(): void {
        this.dictation?.stop();
        this.dictation = null;
        this.recognizing = false;
    }

    /**
     * ends a running dictation without calling back into the destroyed view
     */
    public ngOnDestroy(): void {
        this.dictation?.abort();
        this.dictation = null;
    }
}
