<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\KReports;

use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;
use SpiceCRM\includes\SpiceCache\SpiceCache;
use SpiceCRM\modules\KReports\interfaces\AiCapabilityInterface;
use SpiceCRM\modules\KReports\interfaces\ChartDataInterface;
use SpiceCRM\modules\KReports\interfaces\ChartTypeInterface;
use SpiceCRM\modules\KReports\interfaces\ExporterInterface;
use SpiceCRM\modules\KReports\interfaces\PresentationInterface;
use SpiceCRM\modules\KReports\interfaces\SchedulerHandlerInterface;
use SpiceCRM\modules\KReports\interfaces\VisualizationInterface;
use SpiceCRM\modules\KReports\ReportRunner\ReportRunner;

/**
 * finds the presentations, visualizations, exporters, scheduler handlers, chart types and AI capabilities of the reporter by their interface and maps the id, or the operators, each class declares to it; a class of more replaces one of the core with the same id, a custom class one of both
 */
class KReportFeatureRegistry
{
    /**
     * the directories searched for feature classes below the api root, with their namespace, in the order a later one replaces an id of an earlier one
     */
    private const PARTS = [
        'modules/KReports' => 'SpiceCRM\\modules\\KReports',
        'extensions/modules/KReports' => 'SpiceCRM\\extensions\\modules\\KReports',
        'custom/modules/KReports' => 'SpiceCRM\\custom\\modules\\KReports',
    ];

    /**
     * the feature kinds by the interface their classes implement
     */
    private const KINDS = [
        PresentationInterface::class => 'presentations',
        VisualizationInterface::class => 'visualizations',
        ExporterInterface::class => 'exporters',
        SchedulerHandlerInterface::class => 'schedulerHandlers',
        ChartTypeInterface::class => 'chartTypes',
        AiCapabilityInterface::class => 'aiCapabilities',
    ];

    /**
     * the cache key of the found classes
     */
    private const CACHE_KEY = 'kreports_feature_registry';

    /**
     * the registry of this request
     */
    private static ?KReportFeatureRegistry $instance = null;

    /**
     * the feature classes by kind and id
     * @var array{presentations: array<string, string>, visualizations: array<string, string>, exporters: array<string, string>, schedulerHandlers: array<string, string>, chartTypes: array<string, string>, aiCapabilities: array<string, string>}
     */
    private array $features;

    /**
     * reads the feature classes from the cache, or finds them
     */
    private function __construct()
    {
        $cached = SpiceCache::get(self::CACHE_KEY);
        if (!is_array($cached)) {
            $cached = $this->findFeatures();
            SpiceCache::set(self::CACHE_KEY, $cached);
        }
        $this->features = $cached;
    }

    /**
     * the registry of this request
     * @return KReportFeatureRegistry
     */
    public static function getInstance(): KReportFeatureRegistry
    {
        return self::$instance ??= new KReportFeatureRegistry();
    }

    /**
     * the presentation with the given id, null when it is not installed
     * @param string|null $id
     * @return PresentationInterface|null
     */
    public function getPresentation(?string $id): ?PresentationInterface
    {
        return $this->create('presentations', $id);
    }

    /**
     * the presentation the report is shown in: the plugin of its presentation settings, else its list type; null when it is not installed
     * @param ReportRunner $reportRunner
     * @return PresentationInterface|null
     */
    public function getPresentationForReport(ReportRunner $reportRunner): ?PresentationInterface
    {
        return $this->getPresentation(($reportRunner->report->getPresentationParams()['plugin'] ?? '') ?: $reportRunner->report->listtype);
    }

    /**
     * the visualization with the given id, null when it is not installed
     * @param string|null $id
     * @return VisualizationInterface|null
     */
    public function getVisualization(?string $id): ?VisualizationInterface
    {
        return $this->create('visualizations', $id);
    }

    /**
     * the exporter with the given id, null when it is not installed
     * @param string $id
     * @return ExporterInterface|null
     */
    public function getExporter(string $id): ?ExporterInterface
    {
        return $this->create('exporters', $id);
    }

    /**
     * the scheduler handlers of all installed parts
     * @return SchedulerHandlerInterface[]
     */
    public function getSchedulerHandlers(): array
    {
        return array_values(array_map(fn(string $class): SchedulerHandlerInterface => new $class(), $this->features['schedulerHandlers']));
    }

    /**
     * what the installed features offer the AI report agent, by feature id
     * @return array<string, array{area: string, instructions: string, available?: mixed}>
     */
    public function getAiCapabilities(): array
    {
        return array_map(fn(string $class): array => (new $class())->getAiCapability(), array_filter($this->features['aiCapabilities'] ?? [], 'class_exists'));
    }


    /**
     * the chart types the installed parts offer, each with the dimension settings any part offers it for
     * @return array<string, string[]>
     */
    public function getChartTypes(): array
    {
        $chartTypes = [];
        foreach ($this->getChartTypeFamilies() as $family) {
            foreach ($family->getChartTypes() as $type => $dimensionSettings) {
                $chartTypes[$type] = array_values(array_unique(array_merge($chartTypes[$type] ?? [], $dimensionSettings)));
            }
        }
        return $chartTypes;
    }

    /**
     * the chart options the installed parts add, e.g. waterfall or combo
     * @return string[]
     */
    public function getChartOptions(): array
    {
        return array_values(array_unique(array_merge([], ...array_map(fn(ChartTypeInterface $family): array => $family->getChartOptions(), $this->getChartTypeFamilies()))));
    }

    /**
     * the family that builds the data of a chart type drawn from data of its own, e.g. points or flows; null for the types drawn from categories and series
     * @param string $type
     * @return ChartDataInterface|null
     */
    public function getChartDataFamily(string $type): ?ChartDataInterface
    {
        foreach ($this->getChartTypeFamilies() as $family) {
            if ($family instanceof ChartDataInterface && isset($family->getChartTypes()[$type])) return $family;
        }
        return null;
    }

    /**
     * the chart type families of all installed parts
     * @return ChartTypeInterface[]
     */
    private function getChartTypeFamilies(): array
    {
        return array_values(array_map(fn(string $class): ChartTypeInterface => new $class(), array_filter($this->features['chartTypes'] ?? [], 'class_exists')));
    }

    /**
     * a new object of the feature of the given kind and id, null when none is installed
     * @param string $kind presentations, visualizations or exporters
     * @param string|null $id
     * @return PresentationInterface|VisualizationInterface|ExporterInterface|null
     */
    private function create(string $kind, ?string $id): PresentationInterface|VisualizationInterface|ExporterInterface|null
    {
        $class = $this->features[$kind][$id ?? ''] ?? null;
        return $class && class_exists($class) ? new $class() : null;
    }

    /**
     * the concrete classes of the parts that implement a feature interface, by kind and the id they declare; a part read later replaces an id
     * @return array{presentations: array<string, string>, visualizations: array<string, string>, exporters: array<string, string>, schedulerHandlers: array<string, string>, chartTypes: array<string, string>, aiCapabilities: array<string, string>}
     */
    private function findFeatures(): array
    {
        $features = array_fill_keys(array_values(self::KINDS), []);

        $apiRoot = dirname(__DIR__, 2);
        foreach (self::PARTS as $directory => $namespace) {
            foreach ($this->findClasses($apiRoot . '/' . $directory, $namespace) as $class) {
                $reflection = new ReflectionClass($class);
                if ($reflection->isAbstract() || $reflection->isInterface()) continue;

                foreach (self::KINDS as $interface => $kind) {
                    if (!$reflection->implementsInterface($interface)) continue;
                    $features[$kind][$class::getId()] = $class;
                }
            }
        }

        return $features;
    }

    /**
     * the classes of a part as PSR-4 names them; only files named like a class are loaded, the routes and controllers under api are skipped
     * @param string $directory the absolute path of the part
     * @param string $namespace
     * @return string[]
     */
    private function findClasses(string $directory, string $namespace): array
    {
        if (!is_dir($directory)) return [];

        $classes = [];
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, RecursiveDirectoryIterator::SKIP_DOTS));
        foreach ($files as $file) {
            $relativePath = substr($file->getPathname(), strlen($directory) + 1);
            if ($file->getExtension() !== 'php' || !preg_match('/^[A-Z]\w*$/', $file->getBasename('.php'))) continue;
            if (str_starts_with($relativePath, 'api/')) continue;

            $class = $namespace . '\\' . str_replace('/', '\\', substr($relativePath, 0, -4));
            if (class_exists($class)) $classes[] = $class;
        }
        sort($classes);

        return $classes;
    }
}
