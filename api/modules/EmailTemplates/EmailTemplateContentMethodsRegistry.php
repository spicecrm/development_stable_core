<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\EmailTemplates;

use ReflectionClass;
use ReflectionException;
use ReflectionMethod;
use SpiceCRM\includes\Logger\LoggerManager;
use SpiceCRM\includes\utils\SpiceUtils;
use SpiceCRM\modules\EmailTemplates\interfaces\EmailTemplateContentMethodsI;

/**
 * finds the classes implementing EmailTemplateContentMethodsI in the emailtemplatecontentmethods directories of the modules and resolves the content method of a template to one of their methods
 */
class EmailTemplateContentMethodsRegistry
{
    /**
     * the directory a content methods class lives in
     */
    private const METHODS_DIRECTORY = 'emailtemplatecontentmethods';

    /**
     * the directories holding modules, relative to the api root, with the namespace of their PSR-4 root
     */
    private const MODULE_ROOTS = [
        'modules' => 'SpiceCRM\\modules',
        'include' => 'SpiceCRM\\includes',
        'extensions/modules' => 'SpiceCRM\\extensions\\modules',
        'extensions/include' => 'SpiceCRM\\extensions\\includes',
        'custom/modules' => 'SpiceCRM\\custom\\modules',
        'custom/include' => 'SpiceCRM\\custom\\includes',
    ];

    /**
     * the content methods a template can name: the public methods of the classes implementing EmailTemplateContentMethodsI, sorted by class and method
     * @return array{class: string, method: string, value: string}[] value is what the content_method field stores
     */
    public static function getAvailableMethods(): array
    {
        $methods = [];

        foreach (self::getContentMethodClasses() as $className) {
            foreach (self::getOfferedMethodNames($className) as $methodName) {
                $methods[] = ['class' => $className, 'method' => $methodName, 'value' => "$className->$methodName"];
            }
        }

        usort($methods, fn(array $a, array $b): int => strcmp($a['value'], $b['value']));

        return $methods;
    }

    /**
     * resolves the content method of a template; a method that is not a public method of a class implementing EmailTemplateContentMethodsI is refused with a warning in the log
     * @param string $contentMethod the class with its namespace and the method, separated by ->
     * @return object{class: EmailTemplateContentMethodsI, method: string}|null null when the method does not exist or is not offered
     */
    public static function loadMethod(string $contentMethod): ?object
    {
        $classMethod = SpiceUtils::loadExecutionClassMethod($contentMethod);

        if (!$classMethod) return null;

        if (!$classMethod->class instanceof EmailTemplateContentMethodsI || !in_array($classMethod->method, self::getOfferedMethodNames(get_class($classMethod->class)))) {
            LoggerManager::getLogger()->warn("email template content method $contentMethod is not a public method of a class implementing EmailTemplateContentMethodsI and is not called");
            return null;
        }

        return $classMethod;
    }

    /**
     * the public methods of a content methods class, leaving out static, constructor and magic methods; none when the class does not exist
     * @param string $className the class with its namespace
     * @return string[]
     */
    private static function getOfferedMethodNames(string $className): array
    {
        try {
            $methods = (new ReflectionClass($className))->getMethods(ReflectionMethod::IS_PUBLIC);
        } catch (ReflectionException) {
            return [];
        }
        $methods = array_filter($methods, fn(ReflectionMethod $method): bool => !$method->isStatic() && !$method->isConstructor() && !str_starts_with($method->getName(), '__'));

        return array_map(fn(ReflectionMethod $method): string => $method->getName(), array_values($methods));
    }

    /**
     * the classes implementing EmailTemplateContentMethodsI found in the emailtemplatecontentmethods directories of the modules
     * @return string[] the class names with their namespace
     */
    private static function getContentMethodClasses(): array
    {
        $apiRoot = dirname(__DIR__, 2);
        $classNames = [];

        foreach (self::MODULE_ROOTS as $directory => $namespace) {
            foreach (glob("$apiRoot/$directory/*/" . self::METHODS_DIRECTORY . '/*.php') ?: [] as $file) {
                $moduleDirectory = basename(dirname($file, 2));
                $className = "$namespace\\$moduleDirectory\\" . self::METHODS_DIRECTORY . '\\' . basename($file, '.php');
                if (class_exists($className) && is_subclass_of($className, EmailTemplateContentMethodsI::class)) {
                    $classNames[] = $className;
                }
            }
        }

        return $classNames;
    }
}
