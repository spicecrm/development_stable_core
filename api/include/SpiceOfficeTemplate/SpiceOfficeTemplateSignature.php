<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\SpiceOfficeTemplate;

use SpiceCRM\includes\SpiceBeans\SpiceBean;
use SpiceCRM\includes\SpiceTemplateCompiler\PdfSignatureFieldWriter;

/**
 * signature placeholders of an office file: {{signature:Sig1}} marks where Sig1 is signed,
 * {{signature:Sig1:bean.contact_link}} also names the record that is to sign it, reached through link fields of the bean
 */
class SpiceOfficeTemplateSignature
{
    /** the prefix of a signature placeholder */
    const PREFIX = 'signature:';

    /** what a signature placeholder shows: the line to sign on */
    const LINE = '______________________________';

    /**
     * whether the placeholder marks a signature
     * @param string $variable the placeholder without braces, e.g. signature:Sig1:bean.contact_link
     * @return bool
     */
    public static function isSignatureVariable(string $variable): bool
    {
        return str_starts_with(trim($variable), self::PREFIX);
    }

    /**
     * the value of a signature placeholder: the signature line, with signature fields as link the pdf signature writer turns into a field of that name and signer
     * @param string $variable the placeholder without braces
     * @param SpiceBean $bean the record the file is filled for
     * @param bool $withSignatureField
     * @return string|array{text: string, hyperlink: string}
     */
    public static function getValue(string $variable, SpiceBean $bean, bool $withSignatureField): string|array
    {
        if (!$withSignatureField) return self::LINE;

        [$fieldName, $signerPath] = array_pad(explode(':', substr(trim($variable), strlen(self::PREFIX)), 2), 2, '');
        $signer = self::resolveSigner($bean, trim($signerPath));

        return [
            'text'      => self::LINE,
            'hyperlink' => PdfSignatureFieldWriter::buildLinkUrl(trim($fieldName), $signer?->_module ?? '', $signer?->id ?? ''),
        ];
    }

    /**
     * the record a path like bean.contact_link or bean.account_link.primary_contact_link leads to through link fields, null when the path is empty or a link has no record
     * @param SpiceBean $bean
     * @param string $path
     * @return SpiceBean|null
     */
    private static function resolveSigner(SpiceBean $bean, string $path): ?SpiceBean
    {
        $parts = explode('.', $path);
        if ($path === '' || array_shift($parts) !== 'bean' || empty($parts)) return null;

        $record = $bean;
        foreach ($parts as $part) {
            if (($record->field_defs[$part]['type'] ?? '') !== 'link') return null;
            $record = $record->get_linked_beans($part)[0] ?? null;
            if (!$record) return null;
        }

        return $record;
    }
}
