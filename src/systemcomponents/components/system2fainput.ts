/**
 * @module SystemComponents
 */
import {Component, computed, ElementRef, input, viewChildren} from '@angular/core';
import {ngModelProvider, SystemInputGeneric} from './systeminputgeneric';

/**
 * ngModel two way binding component - input for a numeric 2FA code or token with one box per digit, six by default
 */
@Component({
    selector: 'system-2fa-input',
    templateUrl: '../templates/system2fainput.html',
    providers: [ngModelProvider(System2FAInput)],
    standalone: false
})
export class System2FAInput extends SystemInputGeneric<string> {

    /**
     * the number of digits
     */
    public length = input<number>(6);

    /**
     * the alignment of the boxes in the component
     */
    public align = input<'left' | 'center' | 'right'>('left');

    /**
     * the digits shown in the boxes
     */
    public digits = computed<string[]>(() => Array.from({length: this.length()}, (_, index) => this.value()?.[index] ?? ''));

    /**
     * the inputs of the boxes
     */
    private boxes = viewChildren<ElementRef<HTMLInputElement>>('input');

    /**
     * takes over what was typed, pasted or filled in by the browser, starting at the box, and moves on to the next one
     * @param index
     * @param event
     */
    public enterDigits(index: number, event: Event): void {
        const box = event.target as HTMLInputElement;
        const entered = box.value.replace(/\D/g, '');

        if (entered) this.insertDigits(index, entered);

        // the binding does not reset the box when its digit stays the same
        box.value = this.digits()[index];
    }

    /**
     * fills a pasted code into the boxes
     * @param index
     * @param event
     */
    public pasteDigits(index: number, event: ClipboardEvent): void {
        event.preventDefault();
        const pasted = event.clipboardData.getData('text').replace(/\D/g, '');
        if (pasted) this.insertDigits(pasted.length >= this.length() ? 0 : index, pasted);
    }

    /**
     * removes digits and moves between the boxes with the keyboard
     * @param index
     * @param event
     */
    public handleKey(index: number, event: KeyboardEvent): void {
        switch (event.key) {
            case 'Backspace':
                event.preventDefault();
                this.removeDigit(this.digits()[index] ? index : index - 1);
                break;
            case 'Delete':
                event.preventDefault();
                this.removeDigit(index);
                break;
            case 'ArrowLeft':
                event.preventDefault();
                this.focusBox(index - 1);
                break;
            case 'ArrowRight':
                event.preventDefault();
                this.focusBox(index + 1);
                break;
        }
    }

    /**
     * selects the digit of the focused box, so typing replaces it; an empty box behind a gap passes the focus on to the first empty one
     * @param index
     * @param event
     */
    public selectDigit(index: number, event: FocusEvent): void {
        const firstEmpty = this.value()?.length ?? 0;
        if (index > firstEmpty) {
            this.focusBox(firstEmpty);
            return;
        }
        (event.target as HTMLInputElement).select();
    }

    /**
     * writes digits into the code from the position on and focuses the box behind them
     * @param index
     * @param digits
     */
    private insertDigits(index: number, digits: string): void {
        const code = this.value() ?? '';
        this.setValue((code.slice(0, index) + digits + code.slice(index + digits.length)).slice(0, this.length()));
        this.focusBox(Math.min(index + digits.length, this.length() - 1));
    }

    /**
     * removes the digit at the position, the digits behind it move up
     * @param index
     */
    private removeDigit(index: number): void {
        if (index < 0) return;
        const code = this.value() ?? '';
        this.setValue(code.slice(0, index) + code.slice(index + 1));
        this.focusBox(index);
    }

    /**
     * focuses the box at the position, does nothing outside the code
     * @param index
     */
    private focusBox(index: number): void {
        this.boxes()[index]?.nativeElement.focus();
    }
}
