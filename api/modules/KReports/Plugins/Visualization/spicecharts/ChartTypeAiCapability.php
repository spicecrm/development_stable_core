<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\KReports\Plugins\Visualization\spicecharts;

/**
 * describes a chart type family to the AI report agent: its chart types with the dimension settings each is drawn for, and the options it adds
 */
trait ChartTypeAiCapability
{
    /**
     * when to use the chart types of the family and what they need, for the AI report agent
     * @return string
     */
    abstract protected function getAiInstructions(): string;

    /**
     * the chart types of the family for the AI report agent
     * @return array{area: string, instructions: string, available: array{chartTypes: array<string, string[]>, chartOptions: string[]}}
     */
    public function getAiCapability(): array
    {
        return [
            'area' => 'visualization_params.charts[].type',
            'instructions' => $this->getAiInstructions(),
            'available' => ['chartTypes' => $this->getChartTypes(), 'chartOptions' => $this->getChartOptions()],
        ];
    }
}
