/**
 * @module services
 */
import {inject, Injectable} from '@angular/core';
import {language} from './language.service';
import {SpeechDictationCallbacksI, SpeechDictationI} from './interfaces.service';

declare var window: any;

/**
 * dictation into text inputs and textareas with the speech recognition of the browser: inserts the spoken text at the caret, optionally turning spoken punctuation commands into punctuation
 */
@Injectable({providedIn: 'root'})
export class SpeechDictationService {
    /**
     * label keys of the spoken punctuation and formatting commands with what they are replaced by; the translation of a label lists the words for the command, comma separated
     */
    private static readonly VOICE_COMMAND_LABELS: [string, string][] = [
        ['LBL_VOICECOMMAND_NEW_PARAGRAPH', '\n\n'],
        ['LBL_VOICECOMMAND_PERIOD', '.'],
        ['LBL_VOICECOMMAND_COMMA', ','],
        ['LBL_VOICECOMMAND_QUESTION_MARK', '?'],
        ['LBL_VOICECOMMAND_EXCLAMATION_MARK', '!'],
        ['LBL_VOICECOMMAND_COLON', ':'],
        ['LBL_VOICECOMMAND_SEMICOLON', ';'],
        ['LBL_VOICECOMMAND_HYPHEN', '-'],
        ['LBL_VOICECOMMAND_OPEN_PARENTHESIS', '('],
        ['LBL_VOICECOMMAND_CLOSE_PARENTHESIS', ')'],
        ['LBL_VOICECOMMAND_QUOTATION_MARK', '"'],
    ];

    /**
     * the language of the user, which the browser recognizes and the voice commands are read in
     */
    private language = inject(language);

    /**
     * whether the browser has a speech recognition
     */
    public get isSupported(): boolean {
        return !!(window.SpeechRecognition || window.webkitSpeechRecognition);
    }

    /**
     * starts listening and inserts the spoken text into the value of the field at its caret, replacing a selection; answers null when the browser has no speech recognition
     * @param field the native input or textarea
     * @param value the current value of the field
     * @param withPunctuation whether spoken punctuation commands become punctuation
     * @param callbacks
     */
    public start(field: HTMLInputElement | HTMLTextAreaElement, value: string, withPunctuation: boolean, callbacks: SpeechDictationCallbacksI): SpeechDictationI | null {
        if (!this.isSupported) return null;

        const currentValue = value || '';
        const selectionStart = field.selectionStart ?? currentValue.length;
        const before = currentValue.substring(0, selectionStart);
        const after = currentValue.substring(field.selectionEnd ?? selectionStart);
        const voiceCommands = withPunctuation ? this.buildVoiceCommands() : [];
        let finalText = '';

        const recognition = new (window.SpeechRecognition || window.webkitSpeechRecognition)();
        recognition.continuous = true;
        recognition.lang = this.language.currentlanguage.replace('_', '-');
        recognition.interimResults = true;
        recognition.maxAlternatives = 1;

        recognition.onresult = (event: {resultIndex: number, results: {isFinal: boolean, 0: {transcript: string}}[]}) => {
            let interim = '';
            for (let i = event.resultIndex; i < event.results.length; i++) {
                const transcript = event.results[i][0].transcript;
                if (event.results[i].isFinal) {
                    finalText += withPunctuation ? this.applyPunctuation(transcript, voiceCommands) + ' ' : transcript;
                } else {
                    interim += transcript;
                }
            }
            const caretPosition = (before + finalText + interim).length;
            callbacks.onValue(before + finalText + interim + after);
            requestAnimationFrame(() => field.selectionStart = field.selectionEnd = caretPosition);
        };
        recognition.onerror = () => callbacks.onEnd();
        recognition.onend = () => callbacks.onEnd();
        recognition.start();

        return {
            stop: () => recognition.stop(),
            abort: () => {
                recognition.onresult = null;
                recognition.onerror = null;
                recognition.onend = null;
                recognition.abort();
            }
        };
    }

    /**
     * the patterns of the voice commands in the language of the user
     */
    private buildVoiceCommands(): [RegExp, string][] {
        return SpeechDictationService.VOICE_COMMAND_LABELS
            .map(([labelKey, replacement]): [RegExp, string] => {
                const words = (this.language.getLabel(labelKey) || '')
                    .split(',')
                    .map(word => word.trim())
                    .filter(word => word.length > 0)
                    .map(word => word.replace(/[.*+?^${}()|[\]\\]/g, '\\$&'));
                return words.length ? [new RegExp(`\\b(${words.join('|')})\\b`, 'gi'), replacement] : null;
            })
            .filter((entry): entry is [RegExp, string] => entry !== null);
    }

    /**
     * replaces the voice commands in a recognized text and tidies spacing and capitalisation around the punctuation
     * @param text
     * @param voiceCommands
     */
    private applyPunctuation(text: string, voiceCommands: [RegExp, string][]): string {
        let result = text;
        for (const [pattern, replacement] of voiceCommands) result = result.replace(pattern, replacement);
        return result
            .replace(/\s+([.,;:!?)])/g, '$1')
            .replace(/([.,;:!?])(?=\S)/g, '$1 ')
            .replace(/\(\s+/g, '(')
            .replace(/[ \t]{2,}/g, ' ')
            .replace(/([.!?]\s+|\n\n)(\p{Ll})/gu, (match, punctuation, letter) => punctuation + letter.toUpperCase())
            .trim();
    }
}
