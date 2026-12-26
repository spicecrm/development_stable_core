<?php

namespace SpiceCRM\includes\authentication\SpiceCRMAuthenticate;

/***** SPICE-SUGAR-HEADER-SPACEHOLDER *****/

use DateTime;
use SpiceCRM\extensions\modules\TextMessages\TextMessage;
use SpiceCRM\extensions\modules\TextMessageTemplates\TextMessageTemplate;
use SpiceCRM\includes\authentication\AuthenticationController;
use SpiceCRM\includes\ErrorHandlers\BadRequestException;
use SpiceCRM\includes\ErrorHandlers\Exception;
use SpiceCRM\includes\ErrorHandlers\ForbiddenException;
use SpiceCRM\includes\ErrorHandlers\NotFoundException;
use SpiceCRM\includes\Logger\LoggerManager;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\SpiceGateway\SpiceGatewayClientHandler;
use SpiceCRM\includes\SpiceLanguages\SpiceLanguageManager;
use SpiceCRM\includes\SpiceTemplateCompiler\System;
use SpiceCRM\includes\SugarObjects\SpiceConfig;
use SpiceCRM\includes\TimeDate;
use SpiceCRM\includes\utils\DBUtils;
use SpiceCRM\includes\utils\SecurityUtils;
use SpiceCRM\includes\utils\SpiceUtils;
use SpiceCRM\modules\Emails\Email;
use SpiceCRM\modules\EmailTemplates\EmailTemplate;
use SpiceCRM\modules\UserAccessLogs\UserAccessLog;
use SpiceCRM\modules\Users\User;

/**
 * user password management
 */
class SpiceCRMPasswordUtils
{
    /**
     * @param string $username
     * @param string $newPwd
     * @param false $sendBySystem
     * @return bool
     * @throws Exception | ForbiddenException | NotFoundException
     */
    public function changePassword(string $username, string $newPwd, bool $sendBySystem = false): bool
    {
        if (AuthenticationController::getInstance()->getCanChangePassword() === false) {
            throw new ForbiddenException("Password Change not allowed");
        }

        $userObj = AuthenticationController::getInstance()->getUserByUsername($username);

        $passwordUtils = AuthenticationController::getInstance()->getPasswordUtilsInstance();

        return $passwordUtils->setNewPassword($userObj, $newPwd, $sendBySystem, false);
    }

    /**
     * set new password
     * @param User $userObj
     * @param string $newPassword
     * @param bool $sendByEmail
     * @param bool $systemGeneratedPassword
     * @return bool
     * @throws \Exception
     */
    public function setNewPassword(User $userObj, string $newPassword, bool $sendByEmail, bool $systemGeneratedPassword): bool
    {
        $userObj->setNewPassword($newPassword, $systemGeneratedPassword ? '1' : '0');

        if ($sendByEmail) {
            $configs = self::getSendCredentialConfigs('password');

            if (!$configs->channel) {
                throw new ForbiddenException("Send password not allowed check login management settings");
            }

            $template = null;
            # gateway mailbox does not require email template. The template must be defined on the gateway server
            if ($configs->mailboxId != 'gateway') {
                $template = self::getSelectedTemplate($userObj, 'passwordsetting.send_password_template_id', 'sendPassword', $configs->channel);
            }
            $userObj->sendCredentialToUser($template, 'password', ['password' => $newPassword, 'source_frontend_url' => (new System())->frontend_url()]);
        }

        return true;
    }

    /**
     * check and get the send-credential configs
     * @param string $property the credential property name (password, username)
     * @return object
     * @throws \Exception
     */
    public static function getSendCredentialConfigs(string $property): object
    {
        $sendChannel = SpiceConfig::getInstance()->get("passwordsetting.send_{$property}_channel");
        $mailbox = SpiceConfig::getInstance()->get("passwordsetting.send_{$property}_channel_mailbox_id");

        if (!$mailbox || !$sendChannel) {
            throw new \Exception("send_{$property}_channel is not set in the login management settings");
        }

        return (object)[
            "channel" => $sendChannel,
            "mailboxId" => $mailbox,
        ];
    }

    /**
     * whether users can reset a forgotten password on the login screen, uiAllowForgotPass of config.php applies until the login management has saved the setting
     * @return bool
     */
    public static function isPasswordResetEnabled(): bool
    {
        $config = SpiceConfig::getInstance()->config;

        return (bool)($config['passwordsetting']['allow_password_reset'] ?? $config['uiAllowForgotPass'] ?? false);
    }

    /**
     * hashes a password token together with its user, only the hash is stored
     * @param string $userId
     * @param string $token
     * @return string 32 characters, the length the id of users_password_tokens can hold
     * @throws \Exception when the system has no valid encryption passphrase
     */
    private static function hashToken(string $userId, string $token): string
    {
        return substr(hash_hmac('sha256', "passwordtoken|$userId|$token", SecurityUtils::getPassphrase()), 0, 32);
    }

    /**
     * finds a user by the email address, otherwise by the username
     * @param string $emailOrUsername
     * @return User|null
     * @throws \Exception
     */
    private function findUser(string $emailOrUsername): ?User
    {
        /** @var User $userClass */
        $userClass = BeanFactory::getBean('Users');
        $user = $userClass->retrieve_by_email_address($emailOrUsername);

        if (!$user) {
            # findByUserName does not fill email1, so the user is retrieved again
            $userId = $userClass->findByUserName($emailOrUsername)?->id;
            $user = $userId ? BeanFactory::getBean('Users', $userId) : null;
        }

        return $user && !empty($user->id) ? $user : null;
    }

    /**
     * get the user the token was sent to, every call counts as an attempt and a token is refused after five of them
     * @param string $emailOrUsername
     * @param string $token
     * @return User|null
     * @throws \Exception
     */
    private function getUserByToken(string $emailOrUsername, string $token): ?User
    {
        $user = $this->findUser($emailOrUsername);
        if (!$user) return null;

        $db = DBManagerFactory::getInstance();
        $userId = $db->quote($user->id);

        # counted and committed before the comparison: the request of a wrong token fails, which would roll the count back
        $db->query("UPDATE users_password_tokens SET attempts = attempts + 1 WHERE user_id = '$userId'");
        $db->transactionCommit();

        $expirationTime = (int)(SpiceConfig::getInstance()->config['passwordsetting']['linkexpirationtime'] ?? 5);

        # an expiration time of 0 means the token does not expire
        $whereExpiration = '';
        if ($expirationTime) {
            $generatedAfter = (new DateTime())->setTimestamp(time() - $expirationTime * 60)->format(TimeDate::getInstance()->get_db_date_time_format());
            $whereExpiration = "AND date_generated >= '$generatedAfter'";
        }

        $storedToken = $db->fetchOne("SELECT id FROM users_password_tokens WHERE user_id = '$userId' AND attempts <= 5 $whereExpiration");

        return $storedToken && hash_equals($storedToken['id'], self::hashToken($user->id, $token)) ? $user : null;
    }

    /**
     * reset password by token
     * @param string $emailOrUsername the email address or username the token was requested with
     * @param string $token
     * @param string $password
     * @return bool
     * @throws ForbiddenException when the password reset is disabled
     * @throws BadRequestException when the token is not valid
     * @throws \Exception
     */
    public function resetPasswordByToken(string $emailOrUsername, string $token, string $password): bool
    {
        if (!self::isPasswordResetEnabled()) {
            throw new ForbiddenException('Password reset is disabled');
        }

        $userObj = $this->getUserByToken($emailOrUsername, $token);
        if (!$userObj) {
            throw new BadRequestException("Invalid Token");
        }

        $userObj->setNewPassword($password);

        # a token is valid for one reset only
        $db = DBManagerFactory::getInstance();
        $db->query(sprintf("DELETE FROM users_password_tokens WHERE user_id = '%s'", $db->quote($userObj->id)));

        /** @var UserAccessLog $accessLog */
        $accessLog = BeanFactory::getBean('UserAccessLogs');
        $accessLog->addRecord('pwdreset');

        return true;

    }

    /**
     * get proper token email template
     * @param $userIdOrBean
     * @param $templateType string
     * @param string $channel
     * @return EmailTemplate|TextMessageTemplate
     * @throws \Exception
     */
    public static function getChannelTemplateByType($userIdOrBean, string $templateType, string $channel): EmailTemplate | TextMessageTemplate
    {
        $templateModule = $channel == 'sms' ? 'TextMessageTemplates' : 'EmailTemplates';
        $parentField = $channel == 'sms' ? 'parent_type' : 'for_bean';

        if (!is_object($userIdOrBean)) {
            /** @var User $user */
            $user = BeanFactory::getBean('Users', $userIdOrBean);

            if (empty($user->id)) {
                throw (new Exception("Could not compose $channel. Contact the administrator."))
                    ->setLogMessage("'Could not retrieve user with ID '$userIdOrBean'");
            }
        } else {
            $user = $userIdOrBean;
        }

        $destLang = self::getUserLanguage($user);

        /** @var EmailTemplate | TextMessageTemplate $template */
        $template = BeanFactory::getBean($templateModule);

        if ($template === false) {
            throw new Exception("Unable to instantiate $templateModule. Check if $channel Package loaded");
        }

        $template->retrieve_by_string_fields(['type' => $templateType, 'language' => $destLang]);

        # if no template with the passed language was found, try to find the template in en_us language
        if (empty($template->id)) {

            $template->retrieve_by_string_fields([$parentField => 'Users', 'type' => $templateType, 'language' => 'en_us']);

            if (empty($template->id)) {
                throw (new Exception("Could not compose $channel. Contact the administrator."))
                    ->setLogMessage("'Could not retrieve email template $templateType (for language '$destLang')");
            }
        }

        return $template;
    }

    /**
     * the language of the user, otherwise the default language of the system
     * @param User $user
     * @return string
     * @throws \Exception when the languages cannot be read
     */
    private static function getUserLanguage(User $user): string
    {
        return $user->getPreference('language') ?: SpiceLanguageManager::getSystemDefaultLanguage() ?: 'en_us';
    }

    /**
     * the template selected in the login management, otherwise the one of the type in the language of the user
     * @param User $user
     * @param string $settingName config setting with the id of the selected template, e.g. passwordsetting.send_password_template_id
     * @param string $templateType
     * @param string $channel sms or email
     * @return EmailTemplate|TextMessageTemplate
     * @throws \Exception when there is no template
     */
    public static function getSelectedTemplate(User $user, string $settingName, string $templateType, string $channel): EmailTemplate | TextMessageTemplate
    {
        $templateId = SpiceConfig::getInstance()->get($settingName);
        if ($templateId) {
            /** @var EmailTemplate|TextMessageTemplate|false $template */
            $template = BeanFactory::getBean($channel == 'sms' ? 'TextMessageTemplates' : 'EmailTemplates', $templateId);
            if ($template && !empty($template->id)) return $template;
        }

        return self::getChannelTemplateByType($user, $templateType, $channel);
    }

    /**
     * the message with the token from the template of the channel, a simple text when no template is defined
     * @param User $user
     * @param string $token
     * @param string $channel sms or email
     * @return array{subject: string, body: string} the subject is empty for an sms
     * @throws \Exception when the template cannot be compiled or the label cannot be read
     */
    private static function composeTokenMessage(User $user, string $token, string $channel): array
    {
        try {
            $template = self::getSelectedTemplate($user, "passwordsetting.password_reset_{$channel}_template_id", 'sendTokenForNewPassword', $channel);
        } catch (Exception $e) {
            LoggerManager::getLogger()->warn('login', "No $channel template for the password token, a simple text is sent: {$e->getMessage()}");
            return self::composeSimpleTokenMessage($user, $token, $channel);
        }

        $compiledContent = $template->parse(null, ['token' => $token]);
        if ($channel == 'sms') return ['subject' => '', 'body' => $compiledContent];

        return ['subject' => DBUtils::fromHtml($compiledContent['subject']), 'body' => DBUtils::fromHtml($compiledContent['body_html'])];
    }

    /**
     * the message with the token as a simple text in the language of the user
     * @param User $user
     * @param string $token
     * @param string $channel sms or email
     * @return array{subject: string, body: string} the subject is empty for an sms
     * @throws \Exception when the label cannot be read
     */
    private static function composeSimpleTokenMessage(User $user, string $token, string $channel): array
    {
        $languageManager = SpiceLanguageManager::getInstance();
        $text = $languageManager->getLabel('MSG_PASSWORD_RESET_CODE', self::getUserLanguage($user));
        # getLabel answers the name of the label when it is not translated to the language
        if ($text === 'MSG_PASSWORD_RESET_CODE') $text = $languageManager->getLabel('MSG_PASSWORD_RESET_CODE', 'en_us');

        if ($channel == 'sms') return ['subject' => '', 'body' => "$text: $token"];

        return ['subject' => $text, 'body' => "<p>$text: <b>$token</b></p>"];
    }

    /**
     * send token to user
     * @param string $emailOrUsername
     * @return bool
     * @throws ForbiddenException when the password reset is disabled or no channel is set
     * @throws Exception | \Exception
     */
    public function sendTokenToUser(string $emailOrUsername): bool
    {
        if (!self::isPasswordResetEnabled()) {
            throw new ForbiddenException('Password reset is disabled');
        }

        $db = DBManagerFactory::getInstance();

        $userObj = $this->findUser($emailOrUsername);
        if (!$userObj) {
            throw new Exception("User not found via username/email");
        }

        $email = $userObj->email1;
        $user_id = $userObj->id;
        $token = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $tokenHash = self::hashToken($user_id, $token);

        // store the new token
        $db->query(sprintf("INSERT INTO users_password_tokens ( id, user_id, date_generated, attempts ) VALUES ( '%s', '%s', '%s', 0 )", $tokenHash, ($user_id), TimeDate::getInstance()->nowDb()));

        //delete old token
        $db->query(sprintf("delete from users_password_tokens where id != '%s' and user_id = '%s'", $tokenHash, $user_id));

        $sendChannel = SpiceConfig::getInstance()->get('passwordsetting.send_password_channel');
        $mailboxId = SpiceConfig::getInstance()->get('passwordsetting.send_password_channel_mailbox_id');

        if (!$sendChannel) {
            throw new ForbiddenException("Send token not allowed check login management settings");
        }

        if ($mailboxId == 'gateway') {

            if ($sendChannel == 'sms') {
                SpiceGatewayClientHandler::sendTemplateTypeSMS(
                    $userObj->phone_mobile,'sendTokenForNewPassword', ['token' => $token], $userObj->getPreference('language')
                );
            } else {
                SpiceGatewayClientHandler::sendTemplateTypeEmail(
                    [['type' => 'to', 'email' => $userObj->email1]],'sendTokenForNewPassword', ['token' => $token], $userObj->getPreference('language')
                );
            }

        } else {

            $content = self::composeTokenMessage($userObj, $token, $sendChannel);

            if ($sendChannel == 'sms') {
                /** @var TextMessage $message */
                $message = BeanFactory::newBean('TextMessages');
                $message->description = $content['body'];
                $message->msisdn = $userObj->phone_mobile;
                $message->mailbox_id = $mailboxId;
                $result = $message->send();

                # the sent message is kept as a record, the token must not be readable in it
                $message->description = str_replace($token, '***', $message->description);
                $message->save();
            } else {
                /** @var Email $message */
                $message = BeanFactory::getBean('Emails');
                $message->name = $content['subject'];
                $message->body = $content['body'];
                $message->mailbox_id = $mailboxId;
                $message->addEmailAddress('to', $email);
                $result = $message->sendEmail();
            }

            if (!$result['result']) {
                throw new Exception("Unable to send $sendChannel");
            }
        }

        return true;
    }

    /**
     * get password check regex
     * @return string
     */
    public static function getPwdCheckRegex(): string
    {
        $pwdCheck = '';
        if (@SpiceConfig::getInstance()->config['passwordsetting']['oneupper'])
            $pwdCheck .= '(?=.*[A-Z])';
        if (@SpiceConfig::getInstance()->config['passwordsetting']['onelower'])
            $pwdCheck .= '(?=.*[a-z])';
        if (@SpiceConfig::getInstance()->config['passwordsetting']['onenumber'])
            $pwdCheck .= '(?=.*\d)';
        if (@SpiceConfig::getInstance()->config['passwordsetting']['onespecial'])
            $pwdCheck .= '(?=.*[^a-zA-Z0-9])';
        if (@SpiceConfig::getInstance()->config['passwordsetting']['minpwdlength'])
            $pwdCheck .= '.{' . SpiceConfig::getInstance()->config['passwordsetting']['minpwdlength'] . ',}';
        else
            $pwdCheck .= '.+';
        return $pwdCheck;
    }

    /**
     * @param $lang
     * @return string
     */
    public static function getPwdGuideline( $lang )
    {
        global $app_strings;
        $app_strings = SpiceUtils::returnApplicationLanguage($lang);

        $guideline = '';

        if (SpiceConfig::getInstance()->config['passwordsetting']['oneupper']) {
            $guideline .= $app_strings['MSG_PASSWORD_ONEUPPER'] . ', ';
        }
        if (SpiceConfig::getInstance()->config['passwordsetting']['onelower']) {
            $guideline .= $app_strings['MSG_PASSWORD_ONELOWER'] . ', ';
        }
        if (SpiceConfig::getInstance()->config['passwordsetting']['onenumber']) {
            $guideline .= $app_strings['MSG_PASSWORD_ONENUMBER'] . ', ';
        }
        if (SpiceConfig::getInstance()->config['passwordsetting']['onespecial']) {
            $guideline .= $app_strings['MSG_PASSWORD_ONESPECIAL'] . ', ';
        }
        if (SpiceConfig::getInstance()->config['passwordsetting']['minpwdlength']) {
            $guideline .= SpiceConfig::getInstance()->config['passwordsetting']['minpwdlength'];
            $guideline .= ' ' . $app_strings['LBL_CHARACTERS'] . ', ';
        }
        $guideline = substr($guideline, 0, -2);
        $guideline = ucfirst($guideline);

        $guideline = $app_strings['LBL_AT_LEAST'] . ': ' . $guideline . '.';

        return $guideline;
    }

}
