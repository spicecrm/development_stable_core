import {SldsColorScheme} from "../../services/slds.service";

/**
 * oauth2 config consumed by OAuth2Service; client_secret is never sent to the frontend
 */
export interface Auth2ServiceConfigI {
    client_id: string;
    scope: string;
    /**
     * e.g. https://demo.spicecrm.com/oauth2redirect.html or /oauth2redirect
     */
    redirect_uri: string;
    token_endpoint: string;
    userinfo_endpoint: string;
    login_url: string;
    with_login_hint?: boolean;
}
/**
 * reflects authentication_services joined with the sysauthconfig dictionary fields (client_secret is never sent to the frontend)
 */
export interface AuthServiceI {
    issuer: string;
    name: string;
    icon: string;
    sequence: number;
    issuer_url: string;
    client_id: string;
    scope: string;
    login_url: string;
    token_endpoint: string;
    userinfo_endpoint: string;
    /**
     * e.g. https://demo.spicecrm.com/oauth2redirect.html or /oauth2redirect
     */
    redirect_uri: string;
    with_login_hint?: boolean;
}

/**
 * token response data
 */
export interface TokenObjectI {
    access_token: string,
    refresh_token?: string,
    valid_until?: string
}

/**
 * two factory authentication config object
 */
export interface Config2FAI {
    sms: boolean;
    email: boolean;
    onlogin: {
        enforced: 'always' | 'device_change' | '',
        method: 'sms' | 'one_time_password' | 'email' | 'user_defined';
        trustenabled: boolean
    };
}

/**
 * a user's secrets-vault keypair, derived deterministically from their passkey - the private key
 * never leaves this session's memory and is never persisted anywhere
 */
export interface SecretsKeyPairI {
    privateKey: CryptoKey;
    publicKeyBase64: string;
}

/**
 * one secret's decrypted DEK-wrapping outcome, ready to be sent to the backend as a grant row
 */
export interface SecretGrantWrapI {
    wrappedDek: string;
    dekIv: string;
    ephemeralPublicKey: string;
}

/**
 * one user's wrapped DEK, ready to be sent to the backend as a grant row
 */
export interface SecretUserGrantWrapI extends SecretGrantWrapI {
    userId: string;
}

/**
 * why a secrets-vault operation failed in the browser, each mapped to a label explaining it to the user
 */
export type SecretsVaultErrorCodeT = 'notSupported' | 'passkeyFailed' | 'noMatchingKey' | 'noAccess' | 'recipientsWithoutKey';
/**
 * a single optional 2FA method the user can request a new code with
 */
export interface Optional2FAMethodI {
    value: string;
    label: string;
    address: string;
}

/**
 * the optional 2FA methods the user can request a new code with
 */
export interface Optional2FAMethodsI {
    sms?: Optional2FAMethodI;
    email?: Optional2FAMethodI;
}

/**
 * a registered passkey of the user
 */
export interface PasskeyRegistrationI {
    id: string;
    name: string;
    metadata: { name: string, icon_light: string, icon_dark: string };
}

/**
 * the create args of the passkey registration ceremony, binary values are base64 encoded until converted for the browser
 */
export interface PasskeyCreateArgsI {
    success?: boolean;
    msg?: string;
    secret: string;
    publicKey: PublicKeyCredentialCreationOptions;
}

/**
 * the result of processing a created passkey credential
 */
export interface PasskeyProcessCreateResultI extends PasskeyRegistrationI {
    success: boolean;
    msg?: string;
    credentialId: string;
}

/**
 * username and password credentials emitted by the login form
 */
export interface LoginPasswordCredentialsI {
    type: 'credentials';
    username: string;
    password: string;
    code2fa?: string;
    rememberDevice: boolean;
    keepMeLoggedIn: boolean;
}

/**
 * token credentials (oauth2, passkey) emitted by the login form
 */
export interface LoginTokenCredentialsI {
    type: 'token';
    issuer: string;
    tokenObject: TokenObjectI;
    username?: string;
}

/**
 * the credentials emitted by the login form
 */
export type LoginCredentialsI = LoginPasswordCredentialsI | LoginTokenCredentialsI;

/**
 * the error of a failed login
 */
export interface LoginErrorI {
    /**
     * the reason: 1 invalid user or password, 2 password expired, 3 invalid token, 4 2FA code required, 7 no 2FA method selected, 12 TOTP authentication required
     */
    errorCode: number;
    /**
     * the message of the backend
     */
    message: string;
    /**
     * further details, e.g. the 2FA methods the user can choose from
     */
    details?: {optional2FAMethods?: Optional2FAMethodsI};
}

/**
 * a colour scheme the color scheme button offers
 */
export interface ColorSchemeOptionI {
    /**
     * the scheme the application renders in when the option is chosen
     */
    colorScheme: SldsColorScheme;
    /**
     * the label of the option, e.g. LBL_DARK_MODE
     */
    label: string;
}

/**
 * a language the language button offers
 */
export interface LanguageOptionI {
    /**
     * the code of the language, e.g. de_DE
     */
    code: string;
    /**
     * the language part of the code in capitals, shown in the button, e.g. DE
     */
    shortCode: string;
    /**
     * the name of the language, e.g. Deutsch
     */
    name: string;
}

/**
 * a role assigned to the current user, as the metadata holds it
 */
export interface GlobalUserRoleI {
    /**
     * the id of the role
     */
    id: string;
    /**
     * the technical name, shown when the role has no label
     */
    name: string;
    /**
     * the label key of the role, read in short, default and long length
     */
    label: string;
    /**
     * the slds class that colors the avatar of the role, e.g. slds-icon-custom-111
     */
    icon: string;
}

/**
 * an admin component of the admin navigation the workbench search finds
 */
export interface GlobalAdminComponentI {
    /**
     * the id of the admin component
     */
    id: string;
    /**
     * the component action of the admin component, used in the route admin/:componentAction
     */
    adminaction: string;
    /**
     * the label key of the admin component
     */
    admin_label: string;
    /**
     * the standard icon of the admin component
     */
    icon?: string;
}

/**
 * a group of the admin navigation with the admin components the user may open
 */
export interface GlobalAdminNavigationGroupI {
    /**
     * the id of the group
     */
    id: string;
    /**
     * the label key of the group
     */
    label: string;
    /**
     * the admin components of the group
     */
    groupcomponents: GlobalAdminComponentI[];
}

/**
 * a module or admin component tile of the app launcher
 */
export interface GlobalAppLauncherTileI {
    /**
     * unique key of the tile, the module name or the admin component id
     */
    id: string;
    /**
     * the module the tile shows the icon of, empty for an admin component
     */
    module: string;
    /**
     * the standard icon, set when the module has none of its own
     */
    icon: string;
    /**
     * the translated name shown under the icon
     */
    label: string;
    /**
     * the long translated name shown as title
     */
    title: string;
    /**
     * the lower case text the search matches: the translated name and the technical module name or component action
     */
    searchText: string;
    /**
     * the route the tile navigates to
     */
    route: string[];
}

/**
 * a role of the header role menu with its labels translated
 */
export interface GlobalRoleMenuItemI {
    /**
     * the id of the role
     */
    id: string;
    /**
     * the translated name, the technical name when the role has no label
     */
    name: string;
    /**
     * the translated short name shown in the avatar
     */
    initials: string;
    /**
     * the translated long name, empty when it repeats the name
     */
    description: string;
    /**
     * the slds class that colors the avatar
     */
    icon: string;
}

/**
 * one field rendered in the title of a navigation tab, with the inputs for the field container
 */
export interface GlobalNavigationTabFieldI {
    id: string;
    inputs: {
        field: string;
        fieldconfig: object;
        fielddisplayclass: string;
    };
}

/**
 * the state of the agent session of the current session
 */
export interface AgentSessionStateI {
    active: boolean;
}

/**
 * the agent session that was started, its id is the token the agent authenticates with
 */
export interface AgentSessionStartI {
    id: string;
}

/**
 * the componentconfig of the agent session button: how the instructions are handed over and the link they are opened with
 */
export interface AgentSessionConfigI {
    handover?: 'copy' | 'download' | 'link';
    link?: string;
}

/**
 * the componentconfig of the AI icon on the agent session button
 */
export interface AgentSessionIconConfigI {
    variant: 'mark' | 'muted';
    size: string;
    isDecorative: boolean;
}
