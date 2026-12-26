/**
 * @module GlobalComponents
 */
import {Component, EventEmitter, Output, signal, viewChild} from '@angular/core';
import {configurationService} from '../../services/configuration.service';
import {toast} from '../../services/toast.service';
import {HttpClient} from "@angular/common/http";
import {System2FAInput} from '../../systemcomponents/components/system2fainput';


@Component({
    selector: 'global-login-forgot-password',
    templateUrl: '../templates/globalloginforgotpassword.html',
    standalone: false
})
export class GlobalLoginForgotPassword {
    /**
     * the users email address or name
     *
     * @private
     */
   public emailOrUsername: string = '';

    /**
     * the token the user sends
     *
     * @private
     */
   public token: string = '';

    /**
     * the password entered by the user
     * @private
     */
   public password: string = undefined;

    /**
     * holds the repeated password
     * @private
     */
   public repeatPassword: string = undefined;

    /**
     * the regex to match the password requirements
     * @private
     */
   public pwdCheck: RegExp = new RegExp('//');

    /**
     * the text for the password requriements
     * @private
     */
   public pwdGuideline: string;

    /**
     * the number of digits of the token
     */
    public readonly tokenLength: number = 6;

    /**
     * the label that tells through which channel the token was sent if the account exists
     */
    public tokenSentLabel: string = 'MSG_TOKEN_WAS_SENT_VIA_EMAIL';

    /**
     * indicates that we are sending and thus closes the various inputs and disables the buttons
     *
     * @private
     */
    public sending = signal<boolean>(false);

    /**
     * the screen that is shown, the request of the token or the entry of the token and the new password
     */
    public display = signal<'email' | 'token'>('email');


    /**
     * emit true to close the reset window
     *
     * @private
     */
    @Output()public close: EventEmitter<boolean> = new EventEmitter<boolean>();

    /**
     * keep the active toast if we have one
     *
     * @private
     */
   public activeToast: string;

    /**
     * the input of the token
     */
    private tokenInput = viewChild(System2FAInput);

    constructor(
       public http: HttpClient,
       public configuration: configurationService,
       public toast: toast,
    ) {
        this.getInfo();
    }

    /*
    * retrieve password guideline
    */
   public getInfo() {
        let extConf = this.configuration.getCapabilityConfig('userpassword');
        this.pwdCheck = new RegExp(extConf.regex);

        if (extConf.sendPasswordChannel == 'sms') this.tokenSentLabel = 'MSG_TOKEN_WAS_SENT_VIA_SMS';

        let requArray = [];

        if (extConf.onelower) requArray.push('one lower case');
        if (extConf.oneupper) requArray.push('one upper case');
        if (extConf.onenumber) requArray.push('one number');
        if (extConf.onespecial) requArray.push('one special');
        if (extConf.minpwdlength) {
            requArray.push('minimum length ' + extConf.minpwdlength);
        }

        this.pwdGuideline = requArray.join(', ');
    }

    get pwderror() {
        return this.password && !this.pwdCheck.test(this.password) ? 'Password does not match the Guideline.' : false;
    }

    get pwdreperror() {
        return this.password == this.repeatPassword ? false : 'Inputs for the new Password does not match.'; // does not match password
    }

    /**
     * regex for the email address validation
     *
     * @private
     */
   // public emailValidation = new RegExp('^(([^<>()\\[\\]\\\\.,;:\\s@"]+(\\.[^<>()\\[\\]\\\\.,;:\\s@"]+)*)|(".+"))@((\\[[0-9]{1,3}\\.[0-9]{1,3}\\.[0-9]{1,3}\\.[0-9]{1,3}])|(([a-zA-Z\\-0-9]+\\.)+[a-zA-Z]{2,}))$');


    /**
     * returns
     */
    get emailOrUsernameValid() {
        // return this.emailOrUsername && this.emailOrUsername.length > 0 && this.emailValidation.test(this.emailOrUsername);
        return this.emailOrUsername && this.emailOrUsername.length > 0;
    }

    /**
     * request the token, it is sent through the channel the system is set up for
     *
     * @private
     */
   public sendEmail() {
        if (this.emailOrUsernameValid) {
            // clear an error toast if we have one
            if(this.activeToast){
                this.toast.clearToast(this.activeToast);
            }

            // set to sending and send the request
            this.sending.set(true);
            this.http.get(this.configuration.getBackendUrl() + `/authentication/passwordtoken/email/${encodeURIComponent(this.emailOrUsername)}`).subscribe(
                (res: any) => {
                    this.display.set('token');
                    this.sending.set(false);
                    // the input is rendered and enabled with the next change detection
                    setTimeout(() => this.tokenInput()?.focus());
                },
                (err: any) => {
                    this.activeToast = this.toast.sendToast('There was an error sending the token.', 'error', 'please contact a system administrator');
                    this.sending.set(false);
                }
            );
        }
    }

    /**
     * checks if we have a valid token and a valid password
     */
    get canSendToken() {
        return this.token?.length == this.tokenLength && this.password && !this.pwderror && !this.pwdreperror;
    }

    /**
     * resets the password with the token
     *
     * @private
     */
   public resetPassword() {
        if (this.canSendToken) {
            // clear an error toast if we have one
            if(this.activeToast){
                this.toast.clearToast(this.activeToast);
            }

            // submit the request
            this.sending.set(true);
            this.http.post(
                this.configuration.getBackendUrl() + `/authentication/passwordtoken/token/${this.token}`,
                {
                    emailOrUsername: this.emailOrUsername,
                    newPassword: this.password
                }
            ).subscribe(
                (res: any) => {
                    this.close.emit(true);
                    this.sending.set(false);
                },
                (err: any) => {
                    this.activeToast = this.toast.sendToast('there was an error resetting your password', 'error', 'please contact a system administrator');
                    this.sending.set(false);
                }
            );
        }
    }

}
