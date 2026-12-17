<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\SpiceImageConvert;

use SpiceCRM\includes\ErrorHandlers\Exception;
use SpiceCRM\includes\ErrorHandlers\ServiceUnavailableException;
use SpiceCRM\includes\Logger\LoggerManager;
use SpiceCRM\includes\SpiceCurlWrapper\SpiceCurlWrapper;
use SpiceCRM\includes\SugarObjects\SpiceConfig;

/**
 * client of the image convert service (docker/Dockerfile.imageconvert): reads the pictures embedded in a pdf, crops and turns images
 *
 * the service url is the config value system.imageconverturl
 */
class SpiceImageConvert
{
    /** config value holding the url of the image convert service */
    const CONFIG_SERVICE_URL = 'system.imageconverturl';

    /**
     * the image types an image is cropped in, each with the format the service writes it in and the GD function that writes it
     */
    private const CROP_TYPES = [
        'image/jpeg' => ['format' => 'jpg', 'writer' => 'imagejpeg'],
        'image/png' => ['format' => 'png', 'writer' => 'imagepng'],
        'image/webp' => ['format' => 'webp', 'writer' => 'imagewebp'],
    ];

    /**
     * the jpeg quality a fitted image is written with unless another one is asked for, low enough to keep pdfs small while small print stays sharp
     */
    public const FIT_QUALITY = 75;

    /**
     * whether the url of the service is configured
     * @return bool
     */
    public static function isConfigured(): bool
    {
        $url = SpiceConfig::getInstance()->get(self::CONFIG_SERVICE_URL);

        return is_string($url) && trim($url) !== '';
    }

    /**
     * the configured url of the service without a trailing slash
     * @return string
     * @throws Exception when no service url is configured
     */
    public static function getServiceUrl(): string
    {
        if (!self::isConfigured()) {
            throw new Exception('The image convert service is not configured (' . self::CONFIG_SERVICE_URL . ').');
        }

        return rtrim(trim(SpiceConfig::getInstance()->get(self::CONFIG_SERVICE_URL)), '/');
    }

    /**
     * the pictures embedded in a pdf: through the service when it is configured and answers, otherwise the jpeg streams of the pdf itself
     * @param string $pdf the raw pdf
     * @param string $fileName the name of the file, for the log
     * @return string[] the binary pictures
     */
    public static function extractPdfImages(string $pdf, string $fileName): array
    {
        if (self::isConfigured()) {
            try {
                return self::getPdfImages($pdf);
            } catch (\Exception $e) {
                LoggerManager::getLogger()->error("imageconvert: the pictures of $fileName could not be read: " . $e->getMessage());
            }
        }

        preg_match_all('/\/DCTDecode[^>]*>>\s*stream\r?\n/s', $pdf, $matches, PREG_OFFSET_CAPTURE);
        $images = [];
        foreach ($matches[0] as [$header, $offset]) {
            $start = $offset + strlen($header);
            $end = strpos($pdf, 'endstream', $start);
            if ($end !== false) $images[] = substr($pdf, $start, $end - $start);
        }
        return $images;
    }

    /**
     * the pictures embedded in the pages of a pdf, whatever their encoding, as jpeg, largest first
     * @param string $pdf the raw pdf
     * @param int $minSize pictures smaller than this on either side, e.g. icons, are left out
     * @return string[] the jpegs
     * @throws Exception when the service is not configured or rejects the file
     * @throws ServiceUnavailableException when the service cannot be reached or fails
     */
    public static function getPdfImages(string $pdf, int $minSize = 80): array
    {
        $result = self::post('/images', ['file' => base64_encode($pdf), 'minSize' => $minSize], 'The pictures of the pdf could not be read');

        return array_map(fn(array $image): string => base64_decode($image['data']), $result['images'] ?? []);
    }

    /**
     * the image converted once per output spec of the service: format, crop, rotate, width, height, fit and quality, see docker/imageconvert/app.py
     * @param string $image the binary image
     * @param array<array{format: string, crop?: array{left: float, top: float, right: float, bottom: float}, rotate?: int, width?: int, height?: int, fit?: string, quality?: int}> $outputs
     * @return array<array{format: string, width?: int, height?: int, mimeType?: string, data?: string, error?: string}> one result per output, data being the binary image, an output the service could not write carrying error instead
     * @throws Exception when the service is not configured or rejects the image
     * @throws ServiceUnavailableException when the service cannot be reached or fails
     */
    public static function convertImage(string $image, array $outputs): array
    {
        $result = self::post('/convert', ['image' => base64_encode($image), 'outputs' => $outputs], 'The image could not be converted');

        return array_map(
            fn(array $output): array => isset($output['data']) ? array_merge($output, ['data' => base64_decode($output['data'])]) : $output,
            $result['results'] ?? []
        );
    }

    /**
     * the image turned upright by its exif orientation and scaled down to fit into a box, as jpeg on white: through the service when it is configured and answers, otherwise with GD; a jpeg that fits already is only written anew when that makes it at least a fifth smaller
     * @param string $image the binary image
     * @param array{width: int, height: int, quality?: int} $box the most pixels the image may be wide and high, and the jpeg quality (1..100, default FIT_QUALITY) it is written with
     * @param string $fileName the name of the file, for the log
     * @return string|null the scaled jpeg, null for an image that is to be kept as it is or cannot be read
     */
    public static function fitImage(string $image, array $box, string $fileName): ?string
    {
        [$maxWidth, $maxHeight] = [(int) $box['width'], (int) $box['height']];
        $quality = max(1, min(100, (int) ($box['quality'] ?? self::FIT_QUALITY)));
        $size = @getimagesizefromstring($image);
        if ($size === false || $maxWidth < 1 || $maxHeight < 1) return null;

        $angle = self::exifAngle($image);
        # a photo taken upright is stored on its side, its width is the height it is shown with
        [$width, $height] = abs($angle) == 90 ? [$size[1], $size[0]] : [$size[0], $size[1]];
        $fits = $width <= $maxWidth && $height <= $maxHeight;
        # an image that fits is only worth writing anew when it is a jpeg saved with a higher quality, e.g. a scan
        if ($fits && $size[2] !== IMAGETYPE_JPEG) return null;

        $scale = min($maxWidth / $width, $maxHeight / $height, 1);
        $width = max(1, (int) round($width * $scale));
        $height = max(1, (int) round($height * $scale));

        # the service turns the photo upright before it scales, so it gets the size as shown
        $fitted = self::convertWithService($image, ['format' => 'jpg', 'width' => $width, 'height' => $height, 'quality' => $quality], $fileName);
        if ($fitted === null) {
            if (!self::fitsIntoMemory($size[0] * $size[1])) {
                LoggerManager::getLogger()->error("SpiceImageConvert: $fileName with {$size[0]}x{$size[1]} pixels needs more memory than is left to be scaled with GD, it is kept as it is");
                return null;
            }
            $fitted = self::fitImageWithGD($image, ['width' => $width, 'height' => $height, 'quality' => $quality], $angle);
        }

        if ($fits && $fitted !== null && strlen($fitted) > strlen($image) * 0.8) return null;
        return $fitted;
    }

    /**
     * whether GD can hold an image of the given pixels in the memory left to the process, with room to spare for its scaled copy
     * @param int $pixels
     * @return bool
     */
    private static function fitsIntoMemory(int $pixels): bool
    {
        $limit = trim((string) ini_get('memory_limit'));
        if ($limit === '' || $limit === '-1') return true;

        $bytes = (int) $limit * (['k' => 1024, 'm' => 1048576, 'g' => 1073741824][strtolower(substr($limit, -1))] ?? 1);

        # a true colour pixel takes about five bytes in GD
        return memory_get_usage(true) + $pixels * 5 * 1.2 < $bytes;
    }

    /**
     * the image scaled to a size and then turned, with GD, as jpeg on white
     * @param string $image the binary image
     * @param array{width: int, height: int, quality: int} $box the size once turned and the jpeg quality
     * @param int $angle the counter-clockwise turn GD applies after scaling: 0, 90, -90 or 180
     * @return string|null null for an image GD cannot read
     */
    private static function fitImageWithGD(string $image, array $box, int $angle): ?string
    {
        $source = @imagecreatefromstring($image);
        if ($source === false) return null;

        [$width, $height] = [$box['width'], $box['height']];
        if (abs($angle) == 90) [$width, $height] = [$height, $width];

        # a jpeg has no transparency, so a transparent image is laid on white instead of black
        $scaled = imagecreatetruecolor($width, $height);
        imagefill($scaled, 0, 0, imagecolorallocate($scaled, 255, 255, 255));
        imagecopyresampled($scaled, $source, 0, 0, 0, 0, $width, $height, imagesx($source), imagesy($source));
        unset($source);

        # turned only once it is small, a full size photo turned would hold three copies of itself in memory
        ob_start();
        imagejpeg($angle ? imagerotate($scaled, $angle, 0) : $scaled, null, $box['quality']);
        return ob_get_clean();
    }

    /**
     * the counter-clockwise turn GD needs to show a jpeg upright by its exif orientation, 0 when it carries none or exif cannot be read
     * @param string $image the binary image
     * @return int 0, 90, -90 or 180
     */
    private static function exifAngle(string $image): int
    {
        if (!function_exists('exif_read_data') || !str_starts_with($image, "\xFF\xD8")) return 0;

        $exif = @exif_read_data('data://image/jpeg;base64,' . base64_encode($image));

        # orientation 6 needs a clockwise quarter turn and 8 one the other way
        return [3 => 180, 6 => -90, 8 => 90][$exif['Orientation'] ?? 1] ?? 0;
    }

    /**
     * the part of an image inside a rectangle, turned clockwise, written in the type of the image: through the service when it is configured and answers, otherwise with GD
     * @param string $image the binary image
     * @param array{left: float, top: float, right: float, bottom: float} $crop fractions (0..1) of the image width (left, right) and height (top, bottom)
     * @param int $rotation the clockwise turn applied after the crop: 0, 90, 180 or 270
     * @param string $mimeType the type of the image, one of image/jpeg, image/png and image/webp
     * @param string $fileName the name of the file, for the log
     * @return string|null the cropped image, null for another type or an image that cannot be cropped
     */
    public static function cropImage(string $image, array $crop, int $rotation, string $mimeType, string $fileName): ?string
    {
        $type = self::CROP_TYPES[$mimeType] ?? null;
        if (!$type) return null;

        return self::convertWithService($image, ['format' => $type['format'], 'crop' => $crop, 'rotate' => $rotation], $fileName)
            ?? self::cropImageWithGD($image, $crop, $type['writer'], $rotation);
    }

    /**
     * the image trimmed to the document an agent located on it and turned upright, null where the agent located nothing, the location is out of range or the image cannot be cropped
     * @param string $image the binary image
     * @param object|null $location the image_crop object of the agent response: left, top, right and bottom as fractions of the image size, and top_edge, the edge of the image the top of the document points to
     * @param string $mimeType the type of the image, one of image/jpeg, image/png and image/webp
     * @param string $fileName the name of the file, for the log
     * @return string|null
     */
    public static function cropToDocument(string $image, ?object $location, string $mimeType, string $fileName): ?string
    {
        $rectangle = $location ? self::documentRectangle($location) : null;
        if (!$rectangle) return null;

        $rotation = ['top' => 0, 'right' => 270, 'bottom' => 180, 'left' => 90][$location->top_edge ?? 'top'] ?? 0;

        return self::cropImage($image, $rectangle, $rotation, $mimeType, $fileName);
    }

    /**
     * the rectangle a located document lies in, with a margin of 3% of the image around it so an edge placed slightly inside the paper does not cut it; null for a location that is out of range or leaves too little of the image to be the document
     * @param object $location the image_crop object of the agent response, fractions of the image size
     * @return array{left: float, top: float, right: float, bottom: float}|null
     */
    private static function documentRectangle(object $location): ?array
    {
        $rectangle = [
            'left' => max(0, (float) ($location->left ?? 0) - 0.03),
            'top' => max(0, (float) ($location->top ?? 0) - 0.03),
            'right' => min(1, (float) ($location->right ?? 1) + 0.03),
            'bottom' => min(1, (float) ($location->bottom ?? 1) + 0.03),
        ];
        $width = $rectangle['right'] - $rectangle['left'];
        $height = $rectangle['bottom'] - $rectangle['top'];

        return $width <= 0 || $height <= 0 || $width * $height < 0.05 ? null : $rectangle;
    }

    /**
     * a pdf with one A4 page per image, each image scaled to fit its page and the page turned to landscape for a wide image
     * @param string[] $images the binary images, jpeg, png or webp
     * @param string $title the document title written into the pdf
     * @return string the raw pdf
     * @throws Exception when an image cannot be read
     */
    public static function imagesToPdf(array $images, string $title): string
    {
        $pdf = new \TCPDF('P', 'mm', 'A4', true, 'UTF-8', false);
        $pdf->SetTitle($title);
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetMargins(0, 0, 0);
        $pdf->SetAutoPageBreak(false, 0);

        foreach ($images as $image) {
            $jpeg = self::toJpeg($image);
            [$width, $height] = getimagesizefromstring($jpeg);

            $pdf->AddPage($width > $height ? 'L' : 'P');
            $pdf->Image('@' . $jpeg, 0, 0, $pdf->getPageWidth(), $pdf->getPageHeight(), 'JPG', '', '', false, 300, '', false, false, 0, 'CM');
        }

        return $pdf->Output('', 'S');
    }

    /**
     * the image as jpeg on white, the image itself when it is a jpeg already
     * @param string $image the binary image
     * @return string
     * @throws Exception when the image cannot be read
     */
    private static function toJpeg(string $image): string
    {
        if (str_starts_with($image, "\xFF\xD8")) return $image;

        $source = @imagecreatefromstring($image);
        if ($source === false) {
            throw new Exception('The image cannot be read.');
        }

        # a jpeg has no transparency, so a transparent image is laid on white instead of black
        $canvas = imagecreatetruecolor(imagesx($source), imagesy($source));
        imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255));
        imagecopy($canvas, $source, 0, 0, 0, 0, imagesx($source), imagesy($source));

        ob_start();
        imagejpeg($canvas, null, 90);
        return ob_get_clean();
    }

    /**
     * the image converted by the service to a single output spec, null where the service is not configured, cannot be reached or cannot write it
     * @param string $image the binary image
     * @param array $output the output spec, see convertImage
     * @param string $fileName the name of the file, for the log
     * @return string|null
     */
    private static function convertWithService(string $image, array $output, string $fileName): ?string
    {
        if (!self::isConfigured()) return null;

        try {
            $result = self::convertImage($image, [array_merge(['quality' => 90], $output)])[0] ?? [];
            if (isset($result['data'])) return $result['data'];
            LoggerManager::getLogger()->error("imageconvert: $fileName could not be converted: " . ($result['error'] ?? 'no result'));
        } catch (\Exception $e) {
            LoggerManager::getLogger()->error("imageconvert: $fileName could not be converted: " . $e->getMessage());
        }

        return null;
    }

    /**
     * the part of an image inside a rectangle, cropped and turned with GD
     * @param string $image the binary image
     * @param array{left: float, top: float, right: float, bottom: float} $crop fractions (0..1) of the image width and height
     * @param callable-string $writer the GD function writing the cropped image
     * @param int $rotation the clockwise turn applied after the crop: 0, 90, 180 or 270
     * @return string|null null for an image GD cannot read, crop or turn
     */
    private static function cropImageWithGD(string $image, array $crop, string $writer, int $rotation = 0): ?string
    {
        $source = @imagecreatefromstring($image);
        if ($source === false) return null;

        $width = imagesx($source);
        $height = imagesy($source);
        $left = (int) round($crop['left'] * $width);
        $top = (int) round($crop['top'] * $height);
        $cropped = imagecrop($source, [
            'x' => $left, 'y' => $top,
            'width' => max(1, (int) round($crop['right'] * $width) - $left), 'height' => max(1, (int) round($crop['bottom'] * $height) - $top)
        ]);
        # GD turns counter-clockwise
        if ($cropped !== false && $rotation % 360 !== 0) $cropped = imagerotate($cropped, -$rotation, 0);
        if ($cropped === false) return null;

        ob_start();
        $writer($cropped);
        return ob_get_clean();
    }

    /**
     * the decoded answer of a service endpoint
     * @param string $endpoint the path of the endpoint, e.g. /convert
     * @param array $body the request body
     * @param string $failure what failed, for the exception of a rejected request
     * @return array
     * @throws Exception when the service is not configured or rejects the request
     * @throws ServiceUnavailableException when the service cannot be reached or fails
     */
    private static function post(string $endpoint, array $body, string $failure): array
    {
        $url = self::getServiceUrl() . $endpoint;

        # the request carries the whole file and the answer the images, neither belongs in the api log
        $response = SpiceCurlWrapper::postRequest($url)
            ->setContentType('application/json')
            ->setPostFields($body)
            ->disableLogger()
            ->send();

        $httpCode = $response->getHttpCode();
        $result = json_decode((string) $response->getRawResponse(), true) ?: [];

        if ($httpCode === 0 || $httpCode >= 500) {
            LoggerManager::getLogger()->error("imageconvert: $url answered HTTP $httpCode: " . ($result['error'] ?? $response->getErrors()));
            throw (new ServiceUnavailableException('The image convert service is not available. Contact Admin, see CRM log.'))->setFatal(false);
        }

        if ($httpCode !== 200) {
            throw new Exception("$failure: " . ($result['error'] ?? "HTTP $httpCode"));
        }

        return $result;
    }
}
