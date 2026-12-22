<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\KReports;

use InvalidArgumentException;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Csv as CsvWriter;
use PhpOffice\PhpSpreadsheet\Writer\Exception as WriterException;
use PhpOffice\PhpSpreadsheet\Writer\IWriter;
use SpiceCRM\modules\KReports\ReportRunner\ReportRunner;

/**
 * writes a spreadsheet filled with the data of a report as a file; the core writes csv, KReportMoreExporter of the extension adds xlsx and pdf
 */
class KReportExporter
{
    /**
     * the file type of a csv export
     */
    public const FILE_EXTENSION_CSV = 'csv';

    /**
     * the run of the report whose data is exported
     */
    public readonly ReportRunner $reportRunner;

    /**
     * the report whose data is exported
     */
    public readonly KReport $bean;

    /**
     * the writer of the file type of the export
     */
    protected readonly IWriter $writer;

    /**
     * prepares the export of the spreadsheet in the given file type
     * @param ReportRunner $reportRunner the run of the report whose data the spreadsheet holds
     * @param string $exportTo the file type, e.g. csv
     * @param Spreadsheet $spreadsheet the spreadsheet holding the data of the report
     * @throws InvalidArgumentException when the file type is not supported
     */
    public function __construct(ReportRunner $reportRunner, public readonly string $exportTo, protected readonly Spreadsheet $spreadsheet)
    {
        $this->reportRunner = $reportRunner;
        $this->bean = $reportRunner->report;
        $this->writer = $this->createWriter();
    }

    /**
     * the writer for the file type of the export
     * @return IWriter
     * @throws InvalidArgumentException when the file type is not supported
     */
    protected function createWriter(): IWriter
    {
        if ($this->exportTo !== self::FILE_EXTENSION_CSV) {
            throw new InvalidArgumentException("The report export to {$this->exportTo} is not supported.");
        }
        return new CsvWriter($this->spreadsheet);
    }

    /**
     * writes the file to the output, or as a file to the given name
     * @param string $filename the name of the file, used for a file and for the download name of a document
     * @param string $saveType download sends it to the output, file writes it to the file name
     * @return string|null
     * @throws WriterException when the file cannot be written
     */
    public function export(string $filename, string $saveType = 'download'): ?string
    {
        $this->writer->save($saveType === 'file' ? $filename : 'php://output');
        return null;
    }
}
