<?php


namespace SpiceCRM\includes\SpiceLanguages;

use SpiceCRM\includes\authentication\AuthenticationController;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\SpiceSingleton;
use SpiceCRM\includes\SpiceCache\SpiceCache;
use SpiceCRM\includes\SpiceDictionary\SpiceDictionaryDomainValidations;

/**
 * Class SpiceLanguageManager
 * @package SpiceCRM\includes\SpiceLanguages
 *
 * handles language and labels on the backend with some utility functions
 */
class SpiceLanguageManager extends SpiceSingleton
{
    /**
     * the prefix of the cache key that holds the translated values of all domain validations of a language
     */
    private const DOMAIN_VALIDATION_VALUES_CACHE_KEY = 'domainvalidationvalues.';

    /**
     * the translated values of all domain validations read in this request, per language
     * @var array<string, array<string, array<string, string>>>
     */
    private static array $allDomainValidationValues = [];

    /**
     * the translated values of single domain validations read in this request, per language and domain
     * @var array<string, array<string, array<string, string>>>
     */
    private static array $domainValidationValues = [];

    /**
     * the language of the current user from the user preferences, the system default language when there is no user or the user has none
     * @return string
     * @throws \Exception when the system default language cannot be read
     */
    public static function getCurrentLanguage(): string
    {
        return AuthenticationController::getInstance()->getCurrentUser()?->getPreference('language') ?: self::getSystemDefaultLanguage();
    }

    /**
     * the translated values of all domain validations of a language, per validation name, read once per request and kept in the cache; prefer getDomainValidationValues for a single domain
     * @param string|null $language the language, the language of the current user when null
     * @param string $scope all reads the cache, any other scope rebuilds the lists
     * @return array<string, array<string, string>>
     * @throws \Exception when the language or the validations cannot be read
     */
    public static function getAllDomainValidationValues(?string $language = null, string $scope = 'all'): array
    {
        $language ??= self::getCurrentLanguage();
        if ($scope == 'all' && isset(self::$allDomainValidationValues[$language])) return self::$allDomainValidationValues[$language];

        $cacheKey = self::DOMAIN_VALIDATION_VALUES_CACHE_KEY . $language;
        $translations = $scope == 'all' ? SpiceCache::get($cacheKey) : null;
        if (empty($translations)) {
            $translations = [];
            foreach (SpiceDictionaryDomainValidations::getInstance()->createDictionaryValidationDoms($language) as $domain => $languages) {
                $translations[$domain] = array_column($languages[$language]['values'], 'translation', 'enumvalue');
            }
            SpiceCache::set($cacheKey, $translations);
        }

        return self::$allDomainValidationValues[$language] = $translations;
    }

    /**
     * the translated values of one domain validation, keyed by enum value in the order of the validation, read once per request; empty for an unknown validation
     * @param string $domain the name of the validation, the options of a field
     * @param string|null $language the language, the language of the current user when null
     * @return array<string, string>
     * @throws \Exception when the language cannot be read
     */
    public static function getDomainValidationValues(string $domain, ?string $language = null): array
    {
        $language ??= self::getCurrentLanguage();
        if (isset(self::$allDomainValidationValues[$language])) return self::$allDomainValidationValues[$language][$domain] ?? [];

        return self::$domainValidationValues[$language][$domain] ??= SpiceDictionaryDomainValidations::getInstance()->getTranslatedDomainValidationValues($domain, $language);
    }

    /**
     * removes the translated domain validation values of a language from the cache and from this request
     * @param string $language
     * @return void
     */
    public static function clearDomainValidationValues(string $language): void
    {
        SpiceCache::clear(self::DOMAIN_VALIDATION_VALUES_CACHE_KEY . $language);
        unset(self::$allDomainValidationValues[$language], self::$domainValidationValues[$language]);
    }

    public function getLabel($labelname, $language){
        $handler = new SpiceLanguagesRESTHandler();
        return $handler->getTranslationLabelDataByName($labelname, $language);
    }


    /**
     * the system default language, en_us when none is set
     * @return string
     * @throws \Exception when the languages cannot be read
     */
    public static function getSystemDefaultLanguage(): string
    {
        $defaultLanguage = DBManagerFactory::getInstance()->fetchOne("SELECT language_code FROM syslangs WHERE is_default = 1");
        return $defaultLanguage['language_code'] ?? 'en_us';
    }

    /**
     * set current language
     * @return void
     * @throws \Exception
     */
    public static function setCurrentLanguage(): void
    {
        global $current_language;

        $current_language = self::getSystemDefaultLanguage();

        $current_user = AuthenticationController::getInstance()->getCurrentUser();
        if($current_user) $current_language = $current_user->getPreference('language') ?? $current_language;
    }
}