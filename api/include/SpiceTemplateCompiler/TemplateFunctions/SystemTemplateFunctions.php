<?php

namespace SpiceCRM\includes\SpiceTemplateCompiler\TemplateFunctions;

use Com\Tecnick\Barcode\Barcode;
use DateTime;
use DateTimeZone;
use IntlDateFormatter;
use SpiceCRM\includes\authentication\AuthenticationController;
use SpiceCRM\includes\ErrorHandlers\BadRequestException;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceBeans\SpiceModules;
use SpiceCRM\includes\SpiceTemplateCompiler\Compiler;
use SpiceCRM\includes\SugarObjects\LanguageManager;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\SpiceImageConvert\SpiceImageConvert;
use SpiceCRM\includes\SugarObjects\SpiceConfig;
use SpiceCRM\includes\SysCurrencies\SysCurrencies;
use SpiceCRM\includes\TimeDate;
use SpiceCRM\includes\utils\SpiceUtils;

# use SpiceCRM\includes\utils\SpiceUtils;

class SystemTemplateFunctions {

    static function dateFormat($compiler, $beans, $inputString, $format, $placeHolderForOldLanguageParameter = null){

        if (empty($inputString)) return '';

        # For formatting look here:
        # https://www.php.net/manual/de/datetime.format.php

        $date = DateTime::createFromFormat(TimeDate::getInstance()->get_db_date_time_format(), $inputString);
        if(!$date){
            $date = DateTime::createFromFormat(TimeDate::getInstance()->get_date_time_format(), $inputString);
        }
        if(!$date){
            $date = DateTime::createFromFormat(AuthenticationController::getInstance()->getCurrentUser()->getPreference("datef")." ". AuthenticationController::getInstance()->getCurrentUser()->getPreference("timef"), $inputString);
        }
        if(!$date){
            $date = DateTime::createFromFormat(TimeDate::DB_DATE_FORMAT, $inputString);
        }
        if(!$date){
            $date = DateTime::createFromFormat(AuthenticationController::getInstance()->getCurrentUser()->getPreference("datef"), $inputString);
        }

        return $date ? $date->format( $format ) : $inputString;

    }

    static function dateFormatIntl( $compiler, $beans, $inputString, $format, $language = 'en_US'){

        # For formatting look here:
        # https://unicode-org.github.io/icu/userguide/format_parse/datetime/

        $date = DateTime::createFromFormat(TimeDate::getInstance()->get_db_date_time_format(), $inputString);
        if(!$date){
            $date = DateTime::createFromFormat(TimeDate::getInstance()->get_date_time_format(), $inputString);
        }
        if(!$date){
            $date = DateTime::createFromFormat(AuthenticationController::getInstance()->getCurrentUser()->getPreference("datef")." ". AuthenticationController::getInstance()->getCurrentUser()->getPreference("timef"), $inputString);
        }

        if ( class_exists('IntlDateFormatter')) {
            $formatter = new IntlDateFormatter($language, IntlDateFormatter::SHORT, IntlDateFormatter::SHORT);
            $formatter->setPattern($format);
            return $formatter->format($date);
        } else {
            return '*** Missing PHP Class IntlDateFormatter ***';
        }

    }

    /**
     * The difference to date format is that we need to handle the time as UTC time (use the raw value)
     */
    static function timeFormat($compiler, $beans, $inputString, $format, $placeHolderForOldLanguageParameter = null){
        if (empty($inputString)) return '';

        # For formatting look here:
        # https://www.php.net/manual/de/datetime.format.php

        $time = DateTime::createFromFormat(TimeDate::getInstance()->get_db_time_format(), $inputString);
        if(!$time){
            $time = DateTime::createFromFormat(TimeDate::getInstance()->get_time_format(), $inputString);
        }
        if(!$time){
            $time = DateTime::createFromFormat(AuthenticationController::getInstance()->getCurrentUser()->getPreference("timef")." ". AuthenticationController::getInstance()->getCurrentUser()->getPreference("timef"), $inputString);
        }
        if(!$time){
            $time = DateTime::createFromFormat(TimeDate::DB_TIME_FORMAT, $inputString);
        }
        if(!$time){
            $time = DateTime::createFromFormat(AuthenticationController::getInstance()->getCurrentUser()->getPreference("timef"), $inputString);
        }

        return $time ? $time->format( $format ) : $inputString;
    }
    static function cat( $compiler, $beans, $inputString, $stringToAdd ) {
        return isset( $inputstring[0] ) ? $$inputstring.$stringToAdd : $$inputString;
    }

    static function uppercase( $compiler, $beans, $inputstring ) {
        return strtoupper( $inputstring );
    }

    static function lowercase( $compiler, $beans, $inputstring ) {
        return strtolower( $inputstring );
    }

    static function nl2br( $compiler, $beans, $inputstring ) {
        return nl2br( $inputstring );
    }

    static function truncate( $compiler, $beans, $inputString, $length, $endchars = '' ) {
        if ( !is_numeric( $length ) and !ctype_digit( $length )) {
            throw new BadRequestException('Output template function "truncate": Invalid truncation length "'.$length.'"');
        }
        return substr( $inputString, 0, $length ).$endchars;
    }

    static function replace( $compiler, $beans, $inputString, $needle, $replacement ) {
        return str_replace( $needle, $replacement, $inputString );
    }

    static function capitalize( $compiler, $beans, $inputString ) {
        return ucwords( $inputString );
    }

    /**
     * sorts a list of beans by a sort string like "LEN(itemnr) ASC, itemnr ASC": fields, optionally wrapped in LEN, LENGTH, UPPER or LOWER, each ascending unless DESC follows; anything but a list is returned unchanged
     * @param Compiler $compiler
     * @param array $beans
     * @param mixed $list the beans of a loop
     * @param string $sortString
     * @return mixed
     */
    static function sort($compiler, $beans, $list, $sortString = '')
    {
        if (!is_array($list) || trim((string) $sortString) === '') return $list;

        $terms = self::parseSortTerms((string) $sortString);

        usort($list, function ($left, $right) use ($terms): int {
            foreach ($terms as $term) {
                $result = self::sortValue($left, $term) <=> self::sortValue($right, $term);

                if ($result != 0) return $term['descending'] ? -$result : $result;
            }

            return 0;
        });

        return $list;
    }

    /**
     * splits a sort string into its terms, terms that cannot be read are left out
     * @param string $sortString
     * @return array<int, array{field: string, function: string, descending: bool}>
     */
    private static function parseSortTerms(string $sortString): array
    {
        $terms = [];

        foreach (explode(',', $sortString) as $part) {
            if (!preg_match('/^\s*(?:(\w+)\s*\(\s*(\w+)\s*\)|(\w+))\s*(ASC|DESC)?\s*$/i', $part, $match)) continue;

            $terms[] = [
                'field' => !empty($match[2]) ? $match[2] : $match[3],
                'function' => strtoupper($match[1]),
                'descending' => strtoupper($match[4] ?? '') == 'DESC'
            ];
        }

        return $terms;
    }

    /**
     * the value one bean is sorted by for one term, the function of the term applied to its field
     * @param mixed $bean
     * @param array{field: string, function: string, descending: bool} $term
     * @return int|string
     */
    private static function sortValue($bean, array $term)
    {
        $value = (string) ($bean->{$term['field']} ?? '');

        switch ($term['function']) {
            case 'LEN':
            case 'LENGTH':
                return mb_strlen($value);
            case 'UPPER':
                return mb_strtoupper($value);
            case 'LOWER':
                return mb_strtolower($value);
            default:
                return $value;
        }
    }

    static function spacify( $compiler, $beans, $inputString ) {
        return preg_replace( '#[\w\-](?!$)#', '\\0 ', str_replace( ' ', '   ', $inputString ));
    }

    static function barcode( $compiler, $beans, $inputString, $type = null, $width = null, $height = null, $color = 'black') {
        if( !extension_loaded('gd')) {
            // throw new Exception('Output template function "barcode": GD library not loaded!');
            throw new BadRequestException('Output template function "barcode": GD library not loaded!');
        }
        if ( isset( $width ) and !is_numeric( $width ) and !ctype_digit( $width )) {
            throw new BadRequestException('Output template function "barcode": Invalid barcode width "'.$width.'"');
        }
        if ( isset( $height ) and !is_numeric( $height ) and !ctype_digit( $height )) {
            throw new BadRequestException('Output template function "barcode": Invalid barcode height "'.$height.'"');
        }
        if ( $height === null ) $height = $width;
        if ( $width === null ) $width = 100;
        if ( $height === null ) $height = 100;
        $barcodeFactory = new Barcode(); // instantiate the barcode class
        // generate a barcode
        try {
            $barcode = $barcodeFactory->getBarcodeObj(
                strtoupper( $type ),
                $inputString,
                $width, $height, $color
            );
        } catch (\Exception $e) {
            throw new BadRequestException( 'Output template function "barcode": '.$e->getMessage());
        }
        $barcode->setBackgroundColor('white'); // background color
        # Return the barcode/qrcode as PNG base64 encoded.
        $pngData = $barcode->getPngData();
        return 'data:image/png;base64,'.base64_encode( $pngData );
    }

    // No piping functions (functions without input value):

    static function lorem( $compiler, $beans, $length ) {
        if ( !is_numeric( $length ) and !ctype_digit( $length )) {
            throw new BadRequestException('Output template function "lorem": Missing or invalid text length "'.$length.'".');
        }
        $text = 'Lorem ipsum dolor sit amet, consectetur adipisici elit, sed eiusmod tempor incidunt ut labore et dolore magna aliqua. Ut enim ad minim veniam, quis nostrud exercitation ullamco laboris nisi ut aliquid ex ea commodi consequat. Quis aute iure reprehenderit in voluptate velit esse cillum dolore eu fugiat nulla pariatur. Excepteur sint obcaecat cupiditat non proident, sunt in culpa qui officia deserunt mollit anim id est laborum.';
        if ( strlen( $text ) < $length ) $output = str_pad( $text, $length, $text, STR_PAD_RIGHT );
        else $output = substr( $text, 0, $length );
        $output = trim( $output );
        if ( $output[strlen($output)-1] !== '.' ) $output[strlen($output)-1] = '.';
        return $output;
    }

    static function currentDateTime( $compiler, $beans, $format = null ) {
        if ( !isset( $format[0] )) {
            $current_user = AuthenticationController::getInstance()->getCurrentUser();
            $format = $current_user->getUserDateTimePreferences()['date'];
        }

        $timezone = SpiceConfig::getInstance()->config['default_preferences']['timezone'] ?: 'UTC';

        $now = new DateTime();
        if ( !empty( $tz = SpiceConfig::getInstance()->config['default_preferences']['timezone'] )) {
            $now->setTimezone( new DateTimeZone( $tz ));
        }
        return $now->format( $format );
    }


    /**
     * returns the remote IP address
     *
     * @param $compiler
     * @param $bean
     * @param $format
     * @return string
     */
    /**
     * returns the page header image of the ci manager as data uri, the header image file of the installation when the ci manager has none
     * @param $compiler
     * @param $beans
     * @return string the data uri, empty when there is no header image at all
     * @throws \Exception
     */
    static function ciHeaderImage($compiler, $beans): string
    {
        $asset = DBManagerFactory::getInstance()->fetchOne("SELECT assetvalue FROM sysuiassets WHERE assetkey = 'headerimage'");
        if (!empty($asset['assetvalue'])) return $asset['assetvalue'];

        # the same files the frontend falls back to, in the config folder or the root of the installation
        $root = dirname(__DIR__, 4);
        foreach (["$root/config/assets/images", "$root/assets/images"] as $directory) {
            foreach (['png' => 'image/png', 'gif' => 'image/gif', 'jpg' => 'image/jpeg'] as $extension => $mimeType) {
                $file = "$directory/headerimage.$extension";
                if (file_exists($file)) return "data:$mimeType;base64," . base64_encode(file_get_contents($file));
            }
        }

        return '';
    }

    static function remoteIP( $compiler, $beans ) {
        return $_SERVER['REMOTE_ADDR'];
    }

    /*
    static function shorturl( $longUrl ) {
        return SpiceUtils::createShortUrl( $longUrl );
    }
    */

    /**
     * returns the default country name from the language table
     *
     * @param $inputstring
     * @param $language
     * @return mixed
     */
    static function getCountryName( $compiler, $beans, $inputString, $language = 'en_us') {
        $db = DBManagerFactory::getInstance();
        $c = $db->fetchOne("SELECT * FROM syscountries WHERE cc = " . $db->quoted($inputString));

        // if no country is found return it
        if(!$c) return $inputString;

        // get the label
        $label = $db->fetchOne("SELECT st.* FROM syslanguagetranslations st, syslanguagelabels sl WHERE st.syslanguagelabel_id = sl.id AND sl.name = " . $db->quoted($c['label']) . " AND st.syslanguage = " . $db->quoted($language));

        return $label['translation_default'] ?: $inputString;
    }

    /**
     * formats a number
     *
     * @param $compiler
     * @param $beans
     * @param $inputString
     * @return string
     */
    static function currencyFormatNumber($compiler, $beans, $inputString){

        if (empty($inputString)) return '';

        return SpiceUtils::currencyFormatNumber($inputString);

    }

    /**
     * returns a currency Symbol
     *
     * @param $compiler
     * @param $beans
     * @param $inputString
     * @return string
     */
    static function getCurrencySymbol($compiler, $beans, $inputString){

        if (empty($inputString)) return '';

        $currency = SysCurrencies::getInstance()->getCurrencyByID($inputString);

        return $currency->currency_symbol;

    }

    /**
     * returns a currency ISO4217
     *
     * @param $compiler
     * @param $beans
     * @param $inputString
     * @return string
     */
    static function getCurrencyISO($compiler, $beans, $inputString){

        if (empty($inputString)) return '';

        $currency = SysCurrencies::getInstance()->getCurrencyByID($inputString);

        return $currency->iso4217;

    }

    /**
     * returns a value given in seconds in hh:mm Form at
     *
     * @param $compiler
     * @param $beans
     * @param $inputString
     * @return string
     */
    static function seconds2hours($compiler, $beans, $inputString){

        if (empty($inputString)) return '';

        // Calculate total hours
        $hours = floor((float) $inputString / 3600);

        // Calculate remaining minutes
        $minutes = floor(((float) $inputString / 60) % 60);

        // Format with leading zeros (e.g., 5 becomes 05)
        return sprintf('%d:%02d', $hours, $minutes);
    }

    /**
     * returns the translated singular name of the module of the bean in the language of the template
     *
     * @param Compiler $compiler
     * @param array $beans
     * @return string
     */
    static function moduleName(Compiler $compiler, array $beans): string
    {
        $module = $beans['bean']->_module ?? null;
        if (empty($module)) return '';

        $label = SpiceModules::getInstance()->getModuleDetails($module)['singular_label'] ?? null;
        if (empty($label)) return $module;

        return LanguageManager::getLabelTranslation($label, $compiler->lang)['default'] ?? $module;
    }

    /**
     * returns the translated label of a field of the bean in the language of the template
     *
     * @param Compiler $compiler
     * @param array $beans
     * @param string $fieldName
     * @return string
     */
    static function fieldLabel(Compiler $compiler, array $beans, string $fieldName): string
    {
        $fieldDef = $beans['bean']->field_defs[$fieldName] ?? ['name' => $fieldName];
        return LanguageManager::getFieldLabel($fieldDef, $compiler->lang);
    }

    /**
     * returns the html body of the email template of the given type for the module of the bean, in the language of the template (a template in that language
     * or the translation of another one); the placeholders in it are compiled for the bean; returns an empty string when the module has no such template
     *
     * @param Compiler $compiler
     * @param array $beans
     * @param string $templateType
     * @return string
     */
    static function moduleTemplate(Compiler $compiler, array $beans, string $templateType): string
    {
        $module = $beans['bean']->_module ?? null;
        if (empty($module) || empty($templateType)) return '';

        $db = DBManagerFactory::getInstance();
        $where = "email_templates.type = '{$db->quote($templateType)}' AND email_templates.for_bean = '{$db->quote($module)}'"
            . " AND (email_templates.is_inactive = 0 OR email_templates.is_inactive IS NULL)";
        # a plain query, as the list of the bean applies the ACL of a user and the compiler also runs for requests without one
        $templates = [];
        $result = $db->query("SELECT id, language FROM email_templates WHERE {$where} AND deleted = 0 ORDER BY date_modified DESC");
        while ($row = $db->fetchByAssoc($result)) {
            $templates[] = $row;
        }
        if (empty($templates)) return '';

        $matchingTemplates = array_filter($templates, fn(array $template) => $template['language'] == $compiler->lang);
        $template = BeanFactory::getBean('EmailTemplates', (reset($matchingTemplates) ?: $templates[0])['id'], ['ignoreACL' => true]);
        if ($template->language != $compiler->lang) $template->translateTranslatableFields($compiler->lang);

        return $template->body_html ?? '';
    }


    /**
     * scales every image embedded in the value down to fit into a box and writes it as jpeg, e.g. {bean.file|resizeImage:1300} keeps a document of full size photos small and {bean.file|resizeImage:1300:0:60} also lowers the quality. without a height, or with 0, the width is the most pixels of the longest side
     * @param Compiler $compiler
     * @param array $beans
     * @param string|null $value html with images embedded as base64 data
     * @param int|string $maxWidth the most pixels an image may be wide
     * @param int|string|null $maxHeight the most pixels an image may be high
     * @param int|string|null $quality the jpeg quality 1..100, empty for the default of SpiceImageConvert::FIT_QUALITY
     * @return string the html with the images scaled, images that are kept as they are or cannot be read stay unchanged
     */
    public static function resizeImage($compiler, $beans, $value, $maxWidth, $maxHeight = null, $quality = null): string
    {
        $value = (string) $value;
        $box = ['width' => (int) $maxWidth, 'height' => empty($maxHeight) ? (int) $maxWidth : (int) $maxHeight, 'quality' => empty($quality) ? SpiceImageConvert::FIT_QUALITY : (int) $quality];
        if ($box['width'] < 1 || $box['height'] < 1 || !str_contains($value, ';base64,')) return $value;

        $resized = preg_replace_callback('#(src=["\'])data:(image/[a-z0-9.+-]+);base64,([A-Za-z0-9+/=\s]*+)#', function (array $image) use ($box): string {
            $fitted = SpiceImageConvert::fitImage(base64_decode($image[3]), $box, 'template image');

            return $fitted === null ? $image[0] : $image[1] . 'data:image/jpeg;base64,' . base64_encode($fitted);
        }, $value);

        return $resized ?? $value;
    }
}
