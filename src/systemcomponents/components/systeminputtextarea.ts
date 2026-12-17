/**
 * @module WorkbenchModule
 */
import {
  ChangeDetectorRef, Component, ElementRef, forwardRef, inject, Input, OnDestroy, viewChild,
  ChangeDetectionStrategy
} from '@angular/core';
import {ControlValueAccessor, NG_VALUE_ACCESSOR} from "@angular/forms";
import {SpeechDictationService} from "../../services/speechdictation.service";
import {SpeechDictationI} from "../../services/interfaces.service";


@Component({
    selector: 'system-input-textarea',
    templateUrl: '../templates/systeminputtextarea.html',
    styles: [
        `.slds-textarea.recording {
            animation: systemInputTextareaRecordingGlow 1.4s ease-in-out infinite;
            border-color: transparent;
        }

        @keyframes systemInputTextareaRecordingGlow {
            0%, 100% {
                box-shadow: 0 0 2px 1px rgba(255, 0, 0, .35);
            }
            50% {
                box-shadow: 0 0 7px 2px rgba(255, 0, 0, .75);
            }
        }`
    ],
    providers: [
        {
            provide: NG_VALUE_ACCESSOR,
            useExisting: forwardRef(() => SystemInputTextArea),
            multi: true
        }
    ],
    changeDetection: ChangeDetectionStrategy.Eager,
    standalone: false
})
export class SystemInputTextArea implements ControlValueAccessor, OnDestroy {

    /**
     * for the value accessor
     */
    public onChange: (value: string) => void;
    public onTouched: () => void;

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
     * the number of visible text lines
     */
    @Input() public rows: number = 3;

    /**
     * additional classes to apply to the native textarea, alongside the fixed slds-textarea one
     */
    @Input() public textareaClass: string = '';

    /**
     * additional inline styles to apply to the native textarea, e.g. for dynamic auto-height
     */
    @Input() public textareaStyle: {[klass: string]: any} = {};

    /**
     * Enable the clear button.
     */
    @Input() public showClear = false;

    /**
     * set to false to hide the speech recognition button, e.g. when embedding this component
     * in a context that already offers its own dictation entry point
     */
    @Input() public speechRecognition: boolean = true;

    /**
     * set to enable spoken punctuation/formatting commands (e.g. "comma", "new paragraph")
     * being converted to their punctuation/formatting during speech recognition; disabled by
     * default so raw dictated text isn't unexpectedly rewritten
     */
    @Input('system-input-textarea-punctuation-enabled') public punctuationEnabled: boolean = false;

    @Input('trim') public set _trimInput( flag: boolean ) {
        this.trimInput = flag ? 'blur' : false;
    }
    public trimInput: 'blur'|boolean = false;

    /**
     * set to true to display the input with an error class
     */
    @Input() public haserror: boolean = false;

    /**
     * reference to the native textarea element, used to move keyboard focus into it imperatively
     * and as the target for the speech recognition insertion point
     */
    private textInput = viewChild<ElementRef>('textInput');

    /**
     * true while the native speech recognition is actively listening
     */
    public recognizing: boolean = false;

    /**
     * the running dictation, undefined while none runs
     */
    private dictation: SpeechDictationI | null;

    /**
     * dictates into the textarea
     */
    private speechDictation = inject(SpeechDictationService);

    constructor( private elementRef: ElementRef, private cdRef: ChangeDetectorRef ) { }

    /**
     * focuses the native textarea element, e.g. with {preventScroll: true} so the page does not scroll to it
     * @param options
     * @param caretAt where to leave the cursor, wherever the field was last left where not given
     * @param options
     */
    public focus(options?: FocusOptions, caretAt?: number): void {
        const textarea: HTMLTextAreaElement = this.textInput()?.nativeElement;

        if (!textarea) return;

        textarea.focus(options);

        // where the caller says where the cursor belongs, it goes there rather than wherever the
        // field was last left: text written into the middle of a line is carried on from its end
        if (caretAt !== undefined) textarea.setSelectionRange(caretAt, caretAt);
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
     * re-dispatches the native textarea's focus event on this component's own host element, the
     * same way emitBlur() does for blur, so a parent template can bind (focus) directly on the
     * <system-input-textarea> tag - plain 'focus' events do not bubble, so without this the inner
     * textarea's focus would never reach a listener on the host
     */
    public emitFocus() {
        this.elementRef.nativeElement.dispatchEvent(new Event('focus',{bubbles: true}));
    }

    /**
     * Show the clear button or not.
     */
    public showClearButton() {
        return !this.disabled && this.showClear && this.value;
    }

    /**
     * whether the browser natively supports speech recognition, and the feature isn't disabled
     */
    get speechRecognitionSupported(): boolean {
        return this.speechRecognition && this.speechDictation.isSupported;
    }

    /**
     * starts native browser speech recognition, inserting the recognized text at the caret position
     */
    public startSpeechRecognition(): void {
        const textarea: HTMLTextAreaElement = this.textInput()?.nativeElement;
        if (this.recognizing || this.disabled || !this.speechRecognitionSupported || !textarea) return;

        this.dictation = this.speechDictation.start(textarea, this.value, this.punctuationEnabled, {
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

        // move focus back to the textarea so the mic/stop button doesn't stay focused
        this.focus();
    }

    /**
     * stops a running speech recognition when the textarea loses the focus and passes the blur on to the host
     */
    public onTextareaBlur(): void {
        if (this.recognizing) {
            this.dictation?.stop();
            this.recognizing = false;
        }

        this.emitBlur();
    }

    /**
     * stops the active speech recognition
     */
    public stopSpeechRecognition(): void {
        this.dictation?.stop();
        this.recognizing = false;

        // move focus back to the textarea so the mic/stop button doesn't stay focused
        this.focus();
    }

    /**
     * stops any active speech recognition when the component is destroyed, without calling back into the destroyed view
     */
    public ngOnDestroy(): void {
        this.dictation?.abort();
        this.dictation = null;
        this.recognizing = false;
    }

}
