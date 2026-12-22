<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\KReports\ReportFormatter;

/**
 * how the results of a report are returned: raw for the frontend and every further processing, formatted or with enum labels for an output without frontend
 */
enum ResultFormat
{
    /**
     * the values as read from the database or the snapshot
     */
    case Raw;

    /**
     * every value formatted with the renderer of its field type, e.g. for a CSV file
     */
    case Formatted;

    /**
     * the raw values with the labels of enum values, e.g. for Excel, whose cells format numbers and dates themselves
     */
    case Translated;
}
