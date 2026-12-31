<?php

namespace App\Services\Graphics\Designs;

use App\Models\Event;
use App\Services\Graphics\AbstractEventDesign;
use App\Services\Graphics\PosterLettering;
use App\Services\Media\QrCodeUtils;

/**
 * Rows of flyers, each flyer in the shape its picture has: nothing is cropped. The rows are filled
 * evenly in the events' order, and each is as tall as makes its flyers fill the width.
 */
class RowDesign extends AbstractEventDesign
{
    // A row's height before it is fitted to the width, which sets how large the picture is
    protected const TARGET_HEIGHT = 400;

    protected const MIN_FLYER_WIDTH = 200;

    protected const MAX_FLYER_WIDTH = 600;

    protected const DEFAULT_ASPECT_RATIO = 5 / 6; // Default 5:6 aspect ratio if image fails

    protected const DEFAULT_MAX_PER_ROW = 6; // What Auto is

    protected const MARGIN = 10;

    /** Under the last row, for the credit a hosted graphic carries, so it is not written on a flyer. */
    protected const CREDIT_ROOM = 8;

    /** Between two flyers, and between two rows. */
    protected const GAP = 9;

    /** A row is not blown up past this to fill the width: it stands in the middle instead. */
    protected const MAX_ROW_HEIGHT = 600;

    // The date written above a flyer, on the background itself
    protected const DATE_LINE_HEIGHT = 50;

    protected const DATE_LINE_FONT_SIZE = 34;

    /** How tall the digits of the poster lettering are (option 'date_style'). */
    protected const POSTER_DIGIT_HEIGHT = 40;

    protected const DATE_OVERLAY_HEIGHT = 36;

    protected const DATE_FONT_SIZE = 18;

    // Cache for calculated flyer dimensions
    protected array $flyerDimensions = [];

    // Multi-row layout info
    protected int $maxPerRow;

    protected int $numRows;

    protected array $rowAssignments = [];

    /** @var array<int, int> each row's flyer height */
    protected array $rowHeights = [];

    protected function calculateDimensions(): void
    {
        // Calculate dimensions for each flyer based on actual image aspect ratios
        $this->calculateFlyerDimensions();

        $eventCount = $this->events->count();

        // Nothing to lay out. The row maths below indexes $rowAssignments[0], which does
        // not exist with no events - count(null) is a fatal TypeError, not a warning.
        // GridDesign and ListDesign both guard this; match ListDesign's placeholder
        // canvas. maxPerRow and numRows are typed with no default and are read by the
        // row-info getters, so they have to be set here too.
        if ($eventCount === 0) {
            $this->maxPerRow = 1;
            $this->numRows = 0;
            $this->rowAssignments = [];
            $this->totalWidth = 800;
            $this->totalHeight = 200;

            return;
        }

        $maxPerRowOption = (int) $this->getOption('max_per_row', self::DEFAULT_MAX_PER_ROW);
        $this->maxPerRow = max(1, min($maxPerRowOption, $eventCount)); // Clamp to valid range
        $this->rowAssignments = $this->fillRows(array_column($this->flyerDimensions, 'width'), $this->maxPerRow);
        $this->numRows = count($this->rowAssignments);

        // As wide as the widest row is at its natural height; every other row grows to meet it.
        $this->totalWidth = (self::MARGIN * 2) + max(array_map(
            fn (array $row) => $this->rowWidth($row) + (self::GAP * (count($row) - 1)),
            $this->rowAssignments
        ));

        $this->rowHeights = array_map(function (array $row) {
            $width = $this->totalWidth - (self::MARGIN * 2) - (self::GAP * (count($row) - 1));

            return (int) min(self::MAX_ROW_HEIGHT, round(self::TARGET_HEIGHT * $width / $this->rowWidth($row)));
        }, $this->rowAssignments);

        $this->totalHeight = (self::MARGIN * 2) + array_sum($this->rowHeights)
            + ($this->dateLineHeight() * $this->numRows) + (self::GAP * ($this->numRows - 1))
            + (config('app.hosted') ? self::CREDIT_ROOM : 0);
    }

    /** The width of a row's flyers at their natural height, without the gaps. */
    private function rowWidth(array $row): int
    {
        return array_sum(array_map(fn (int $i) => $this->flyerDimensions[$i]['width'], $row));
    }

    /** What a date written above each flyer takes of a row's height. */
    private function dateLineHeight(): int
    {
        return $this->getOption('date_position') === 'above' ? self::DATE_LINE_HEIGHT : 0;
    }

    /**
     * The flyers in rows, in their order: as few rows as hold them, each as near as can be to the
     * same width, the shorter ones first. Filling each row to the brim left one flyer alone on the last.
     *
     * @param  array<int, int>  $widths
     * @return array<int, array<int, int>>
     */
    private function fillRows(array $widths, int $maxPerRow): array
    {
        $count = count($widths);
        $rows = (int) ceil($count / $maxPerRow);

        // $best[$r][$n]: the first $n flyers in $r rows, as [sum of the rows' squared widths, where the last row starts].
        $best = [[0 => [0, 0]]];
        for ($r = 1; $r <= $rows; $r++) {
            for ($n = $r; $n <= min($count, $r * $maxPerRow); $n++) {
                $width = 0;
                for ($start = $n - 1; $start >= max(0, $n - $maxPerRow); $start--) {
                    $width += $widths[$start];
                    if (isset($best[$r - 1][$start])) {
                        $cost = $best[$r - 1][$start][0] + ($width ** 2);
                        if (! isset($best[$r][$n]) || $cost <= $best[$r][$n][0]) {
                            $best[$r][$n] = [$cost, $start];
                        }
                    }
                }
            }
        }

        $filled = [];
        for ($r = $rows, $end = $count; $r > 0; $r--) {
            $start = $best[$r][$end][1];
            array_unshift($filled, range($start, $end - 1));
            $end = $start;
        }

        return $filled;
    }

    /**
     * Calculate dimensions for each flyer based on actual image aspect ratios
     */
    protected function calculateFlyerDimensions(): void
    {
        $this->flyerDimensions = [];

        foreach ($this->events as $index => $event) {
            $imageUrl = $event->flyer_image_url;
            $aspectRatio = self::DEFAULT_ASPECT_RATIO;

            if ($imageUrl && $this->isValidImageUrl($imageUrl)) {
                $imageDims = $this->getImageDimensions($imageUrl);
                if ($imageDims) {
                    $aspectRatio = $imageDims['width'] / $imageDims['height'];
                }
            }

            // Calculate width based on target height and aspect ratio
            $calculatedWidth = (int) (self::TARGET_HEIGHT * $aspectRatio);

            // Clamp width to min/max bounds
            $finalWidth = max(self::MIN_FLYER_WIDTH, min(self::MAX_FLYER_WIDTH, $calculatedWidth));

            $this->flyerDimensions[$index] = [
                'width' => $finalWidth,
                'height' => self::TARGET_HEIGHT,
                'aspect_ratio' => $aspectRatio,
            ];
        }
    }

    /**
     * Get image dimensions from URL
     * Uses aggressive timeouts - better to use default aspect ratio than hang the request
     */
    protected function getImageDimensions(string $url): ?array
    {
        try {
            // Read own-host assets from local disk; fetch external URLs SSRF-safely
            // (validated + IP-pinned). A short timeout is used because a default
            // aspect ratio is better than hanging the graphic generation.
            $imageData = $this->fetchImageData($url, 5);
            if ($imageData === false) {
                return null;
            }

            $info = @getimagesizefromstring($imageData);
            if ($info && $info[0] > 0 && $info[1] > 0) {
                return [
                    'width' => $info[0],
                    'height' => $info[1],
                ];
            }

            return null;
        } catch (\Exception $e) {
            return null;
        }
    }

    protected function generateEventLayout(): void
    {
        $y = self::MARGIN + $this->headerHeight + $this->headerTextHeight;

        foreach ($this->rowAssignments as $rowIndex => $eventIndices) {
            $height = $this->rowHeights[$rowIndex];
            $scale = $height / self::TARGET_HEIGHT;
            $rowWidth = ($this->rowWidth($eventIndices) * $scale) + (self::GAP * (count($eventIndices) - 1));

            // The first event of a right-to-left schedule stands on the right
            $eventIndices = $this->rtl ? array_reverse($eventIndices) : $eventIndices;

            // Positions are kept unrounded, so the last flyer ends where the row does
            $x = ($this->totalWidth - $rowWidth) / 2;
            foreach ($eventIndices as $eventIndex) {
                $end = $x + ($this->flyerDimensions[$eventIndex]['width'] * $scale);
                $left = (int) round($x);
                $this->generateSingleFlyer($this->events[$eventIndex], $left, $y, (int) round($end) - $left, $height, $eventIndex + 1);
                $x = $end + self::GAP;
            }

            $y += $this->dateLineHeight() + $height + self::GAP;
        }
    }

    protected function generateSingleFlyer(Event $event, int $x, int $y, int $width, int $height, int $eventNumber = 0): void
    {
        $datePosition = $this->getOption('date_position');

        if ($datePosition === 'above') {
            $this->addDateAbove($event, $x, $y, $width);
        }
        $flyerY = $y + $this->dateLineHeight();

        // Add the event flyer image
        $this->addEventFlyerImage($event, $x, $flyerY, $width, $height);

        // Add date overlay on top of flyer if requested
        if ($datePosition === 'overlay') {
            $this->addDateOverlay($event, $x, $flyerY, $width);
        }

        // Add QR code to the bottom left corner
        $this->addEventQRCode($event, $x, $flyerY, $width, $height);

        // Add number badge if enabled
        if ($eventNumber > 0 && $this->getOption('number_events')) {
            $this->addNumberBadge($x, $flyerY, $eventNumber, $width);
        }
    }

    protected function addEventFlyerImage(Event $event, int $x, int $y, int $width, int $height): void
    {
        $imageUrl = $event->flyer_image_url;

        if ($imageUrl && $this->isValidImageUrl($imageUrl)) {
            $this->loadAndDisplayEventImage($imageUrl, $x, $y, $width, $height);
        } else {
            $this->createPlaceholderBackground($x, $y, $width, $height);
        }
    }

    protected function loadAndDisplayEventImage(string $imageUrl, int $x, int $y, int $width, int $height): void
    {
        try {
            $sourceImage = null;

            // Handle both local and remote images
            if (filter_var($imageUrl, FILTER_VALIDATE_URL)) {
                // Remote image - fetch SSRF-safely (own-host assets are read from
                // local disk; external URLs are validated + IP-pinned).
                $imageData = $this->fetchImageData($imageUrl);
                if ($imageData === false) {
                    $this->createPlaceholderBackground($x, $y, $width, $height);

                    return;
                }

                $sourceImage = $this->safeImageCreateFromString($imageData);
            } else {
                // Local image
                $possiblePaths = [
                    public_path($imageUrl),
                    public_path('storage/'.$imageUrl),
                    public_path('images/'.$imageUrl),
                    $imageUrl,
                ];

                foreach ($possiblePaths as $path) {
                    if (file_exists($path)) {
                        $imageData = file_get_contents($path);
                        $sourceImage = $this->safeImageCreateFromString($imageData);
                        if ($sourceImage) {
                            break;
                        }
                    }
                }

                if (! $sourceImage) {
                    $this->createPlaceholderBackground($x, $y, $width, $height);

                    return;
                }
            }

            if ($sourceImage === false) {
                $this->createPlaceholderBackground($x, $y, $width, $height);

                return;
            }

            // Resize and display the image
            $this->resizeAndDisplayImage($sourceImage, $x, $y, $width, $height);

            imagedestroy($sourceImage);

        } catch (\Exception $e) {
            $this->createPlaceholderBackground($x, $y, $width, $height);
        }
    }

    protected function resizeAndDisplayImage($sourceImage, int $x, int $y, int $width, int $height): void
    {
        $sourceWidth = imagesx($sourceImage);
        $sourceHeight = imagesy($sourceImage);

        // Create temp image for the flyer
        $tempImage = imagecreatetruecolor($width, $height);
        if (! $tempImage) {
            $this->createPlaceholderBackground($x, $y, $width, $height);

            return;
        }

        // Enable alpha blending
        imagealphablending($tempImage, false);
        imagesavealpha($tempImage, true);

        // Create transparent background
        $transparent = imagecolorallocatealpha($tempImage, 0, 0, 0, 127);
        imagefill($tempImage, 0, 0, $transparent);

        // Calculate how to fit the image - cover the area while maintaining aspect ratio
        $sourceAspectRatio = $sourceWidth / $sourceHeight;
        $targetAspectRatio = $width / $height;

        if ($sourceAspectRatio > $targetAspectRatio) {
            // Source is wider - crop left/right
            $sourceCropWidth = (int) ($sourceHeight * $targetAspectRatio);
            $sourceCropX = (int) (($sourceWidth - $sourceCropWidth) / 2);

            imagecopyresampled(
                $tempImage, $sourceImage,
                0, 0, $sourceCropX, 0,
                $width, $height,
                $sourceCropWidth, $sourceHeight
            );
        } else {
            // Source is taller - crop top/bottom
            $sourceCropHeight = (int) ($sourceWidth / $targetAspectRatio);
            $sourceCropY = (int) (($sourceHeight - $sourceCropHeight) / 2);

            imagecopyresampled(
                $tempImage, $sourceImage,
                0, 0, 0, $sourceCropY,
                $width, $height,
                $sourceWidth, $sourceCropHeight
            );
        }

        // Apply rounded corners
        $this->applyRoundedCorners($tempImage, $width, $height);

        // Copy to main canvas
        imagecopy($this->im, $tempImage, $x, $y, 0, 0, $width, $height);

        imagedestroy($tempImage);
    }

    /**
     * Apply rounded corners to an image using alpha blending
     */
    protected function applyRoundedCorners($image, int $width, int $height): void
    {
        $cornerRadius = $this->getCornerRadius();
        if ($cornerRadius === 0) {
            return;
        }

        $mask = imagecreatetruecolor($width, $height);
        if (! $mask) {
            return;
        }

        imagealphablending($mask, false);
        imagesavealpha($mask, true);

        $transparent = imagecolorallocatealpha($mask, 0, 0, 0, 127);
        imagefill($mask, 0, 0, $transparent);

        $white = imagecolorallocate($mask, 255, 255, 255);

        // Fill main rectangle
        imagefilledrectangle($mask, $cornerRadius, 0, $width - $cornerRadius - 1, $height - 1, $white);
        imagefilledrectangle($mask, 0, $cornerRadius, $width - 1, $height - $cornerRadius - 1, $white);

        // Fill corners
        imagefilledellipse($mask, $cornerRadius, $cornerRadius, $cornerRadius * 2, $cornerRadius * 2, $white);
        imagefilledellipse($mask, $width - $cornerRadius - 1, $cornerRadius, $cornerRadius * 2, $cornerRadius * 2, $white);
        imagefilledellipse($mask, $cornerRadius, $height - $cornerRadius - 1, $cornerRadius * 2, $cornerRadius * 2, $white);
        imagefilledellipse($mask, $width - $cornerRadius - 1, $height - $cornerRadius - 1, $cornerRadius * 2, $cornerRadius * 2, $white);

        $this->applyMaskToImage($image, $mask);

        imagedestroy($mask);
    }

    /**
     * Apply a mask to an image to create transparency
     */
    protected function applyMaskToImage($image, $mask): void
    {
        $width = imagesx($image);
        $height = imagesy($image);

        for ($y = 0; $y < $height; $y++) {
            for ($x = 0; $x < $width; $x++) {
                $maskColor = imagecolorat($mask, $x, $y);
                $imageColor = imagecolorat($image, $x, $y);

                $maskR = ($maskColor >> 16) & 0xFF;
                $maskG = ($maskColor >> 8) & 0xFF;
                $maskB = $maskColor & 0xFF;

                if ($maskR < 128 && $maskG < 128 && $maskB < 128) {
                    $r = ($imageColor >> 16) & 0xFF;
                    $g = ($imageColor >> 8) & 0xFF;
                    $b = $imageColor & 0xFF;

                    $newColor = imagecolorallocatealpha($image, $r, $g, $b, 127);
                    imagesetpixel($image, $x, $y, $newColor);
                }
            }
        }
    }

    protected function createPlaceholderBackground(int $x, int $y, int $width, int $height): void
    {
        $tempImage = imagecreatetruecolor($width, $height);
        if (! $tempImage) {
            return;
        }

        imagealphablending($tempImage, false);
        imagesavealpha($tempImage, true);

        $transparent = imagecolorallocatealpha($tempImage, 0, 0, 0, 127);
        imagefill($tempImage, 0, 0, $transparent);

        $bgColor = $this->c['white'];
        $borderColor = $this->c['accent'];

        imagefilledrectangle($tempImage, 0, 0, $width, $height, $bgColor);
        imagerectangle($tempImage, 0, 0, $width - 1, $height - 1, $borderColor);

        $this->applyRoundedCorners($tempImage, $width, $height);

        imagecopy($this->im, $tempImage, $x, $y, 0, 0, $width, $height);

        imagedestroy($tempImage);
    }

    /**
     * Generate and add a QR code for the event
     */
    protected function addEventQRCode(Event $event, int $x, int $y, int $width, int $height): void
    {
        if (! $this->drawsQrCodes()) {
            return;
        }

        try {
            $eventUrl = $event->getGuestUrl($this->role->subdomain);
            if ($this->directRegistration && $event->registrationHref()) {
                if (str_contains($eventUrl, '?')) {
                    $eventUrl = str_replace('?', '/?', $eventUrl);
                } else {
                    $eventUrl .= '/';
                }
            }

            $qrCodeImageData = QrCodeUtils::png($eventUrl, 300, self::QR_CODE_MARGIN);

            $qrCodeImage = imagecreatefromstring($qrCodeImageData);
            if (! $qrCodeImage) {
                return;
            }

            $actualQRWidth = imagesx($qrCodeImage);
            $actualQRHeight = imagesy($qrCodeImage);

            // Position at bottom left
            $qrX = $x + self::QR_CODE_PADDING;
            $qrY = $y + $height - self::QR_CODE_SIZE - self::QR_CODE_PADDING;

            imagecopyresampled(
                $this->im,
                $qrCodeImage,
                $qrX,
                $qrY,
                0,
                0,
                self::QR_CODE_SIZE,
                self::QR_CODE_SIZE,
                $actualQRWidth,
                $actualQRHeight
            );

            imagedestroy($qrCodeImage);

        } catch (\Exception $e) {
            // Continue without QR code if there's an error
        }
    }

    /**
     * Add date overlay on top of the flyer image
     * Semi-transparent dark background with white text
     */
    protected function addDateOverlay(Event $event, int $x, int $y, int $width): void
    {
        $text = $this->getOverlayText($event);

        // Create semi-transparent dark background at top of flyer
        $bgColor = imagecolorallocatealpha($this->im, 0, 0, 0, 50); // ~60% opacity
        imagefilledrectangle(
            $this->im,
            $x,
            $y,
            $x + $width,
            $y + self::DATE_OVERLAY_HEIGHT,
            $bgColor
        );

        // Calculate text position (centered)
        // Use getSmartFontPath for consistent font selection with addText()
        $fontPath = $this->getSmartFontPath($text, 'bold');
        $fontSize = self::DATE_FONT_SIZE;
        $textWidth = $this->getTextWidth($text, $fontSize, $fontPath);
        $leftOffset = $this->getTextLeftOffset($text, $fontSize, $fontPath);
        $textX = $x + ($width - $textWidth) / 2 - $leftOffset;
        $textY = $y + 10; // Padding from top

        // Add white text
        $this->addText($text, (int) $textX, $textY, $fontSize, $this->c['white'], 'bold');
    }

    /**
     * The date above its flyer: large, on the background itself, in the schedule's own font color
     * where that can be read there and in black or white where it cannot.
     */
    protected function addDateAbove(Event $event, int $x, int $y, int $width): void
    {
        $text = $this->sanitizeText($this->getOverlayText($event));
        $color = $this->readableOn($x, $y, $width, self::DATE_LINE_HEIGHT);

        if ($this->getOption('date_style') === 'poster'
            && PosterLettering::draw($this->im, $text, $x, $y, $width, self::DATE_LINE_HEIGHT, self::POSTER_DIGIT_HEIGHT, $color)) {
            return;
        }

        $fontPath = $this->getSmartFontPath($text, 'bold');
        $fontSize = self::DATE_LINE_FONT_SIZE;
        while ($fontSize > self::DATE_FONT_SIZE && $this->getTextWidth($text, $fontSize, $fontPath) > $width) {
            $fontSize--;
        }

        $textWidth = $this->getTextWidth($text, $fontSize, $fontPath);
        $textX = (int) ($x + (($width - $textWidth) / 2) - $this->getTextLeftOffset($text, $fontSize, $fontPath));
        $textY = (int) ($y + ((self::DATE_LINE_HEIGHT - $this->getTextHeight($text, $fontSize, $fontPath)) / 2));

        // Drawn twice, a pixel apart, for the weight of a poster's lettering
        $this->addText($text, $textX, $textY, $fontSize, $color, 'bold');
        $this->addText($text, $textX + 1, $textY, $fontSize, $color, 'bold');
    }

    /**
     * The font color, black or white: the first that reads on what is drawn in this box. Over a
     * busy picture none of them reads everywhere, so there the box is evened out first.
     */
    private function readableOn(int $x, int $y, int $width, int $height): int
    {
        $grounds = [];
        for ($atY = $y; $atY < $y + $height; $atY += 5) {
            for ($atX = $x; $atX < $x + $width; $atX += 8) {
                $grounds[] = $this->luminance(imagecolorat($this->im, $atX, $atY));
            }
        }
        sort($grounds);
        $count = count($grounds);
        // Nine tenths of the box decide, so a stray line in a drawing does not
        [$darkest, $lightest] = [$grounds[(int) ($count / 20)], $grounds[(int) (($count - 1) * 0.95)]];
        $contrast = fn (float $ink) => min(array_map(
            fn (float $ground) => (max($ink, $ground) + 0.05) / (min($ink, $ground) + 0.05),
            [$darkest, $lightest]
        ));

        if ($contrast($this->luminance($this->c['font'])) >= 4.5) {
            return $this->c['font'];
        }

        $dark = $contrast(0.0) >= $contrast(1.0);
        if (max($contrast(0.0), $contrast(1.0)) < 4.5) {
            $shade = $dark ? 255 : 0;
            $even = imagecolorallocatealpha($this->im, $shade, $shade, $shade, 45);
            imagefilledrectangle($this->im, $x, $y, $x + $width - 1, $y + $height - 1, $even);
        }

        return $dark ? $this->c['black'] : $this->c['white'];
    }

    /** WCAG's relative luminance of a color, 0 to 1. */
    private function luminance(int $color): float
    {
        $channel = function (int $value): float {
            $value /= 255;

            return $value <= 0.03928 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
        };

        return 0.2126 * $channel(($color >> 16) & 0xFF) + 0.7152 * $channel(($color >> 8) & 0xFF) + 0.0722 * $channel($color & 0xFF);
    }

    /** A header made for these rows is as wide as they are: up to a quarter of that tall, it is drawn whole. */
    protected function maxHeaderHeight(): int
    {
        return max(parent::maxHeaderHeight(), (int) ($this->totalWidth / 4));
    }

    /** The background is what the dates and the gaps are made of: at full strength, as on the schedule's page. */
    protected function backgroundStrength(): int
    {
        return 100;
    }

    protected function brandingPadding(): int
    {
        return 5;
    }

    /** The flyers stand edge to edge, corners and all. */
    protected function getCornerRadius(): int
    {
        return 0;
    }

    // Public getter methods for row information
    public function getRowInfo(): array
    {
        return [
            'target_height' => self::TARGET_HEIGHT,
            'min_flyer_width' => self::MIN_FLYER_WIDTH,
            'max_flyer_width' => self::MAX_FLYER_WIDTH,
            'margin' => self::MARGIN,
            'corner_radius' => self::CORNER_RADIUS,
            'total_width' => $this->getWidth(),
            'total_height' => $this->getHeight(),
            'event_count' => $this->events->count(),
            'max_per_row' => $this->maxPerRow,
            'num_rows' => $this->numRows,
            'flyer_dimensions' => $this->flyerDimensions,
        ];
    }

    public function getCurrentRowLayout(): array
    {
        return [
            'event_count' => $this->events->count(),
            'total_width' => $this->getWidth(),
            'total_height' => $this->getHeight(),
            'aspect_ratio' => $this->getHeight() > 0 ? round($this->getWidth() / $this->getHeight(), 2) : 0,
            'max_per_row' => $this->maxPerRow,
            'num_rows' => $this->numRows,
            'flyer_dimensions' => $this->flyerDimensions,
        ];
    }
}
