<?php

namespace App\Services\Graphics;

use App\Models\Event;
use App\Models\Role;
use App\Services\GuestPages\Aurora;
use App\Services\Media\ImageUtils;
use App\Services\Outbound\SafeFetch;
use App\Services\Schedules\ScheduleUrls;
use App\Services\Storage\StoredFiles;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

abstract class AbstractEventDesign
{
    /**
     * How hard the finished picture is pressed, 0 to 9. The picture is the same at every level. At 9
     * that was four fifths of the time a graphic took (3.4 s of 4.3 for twenty flyers, three times
     * that on a small server, with a web worker held) for a file three percent smaller.
     */
    private const PNG_LEVEL = 5;

    protected Role $role;

    protected Collection $events;

    protected $im;

    protected array $c = [];

    // Common configuration
    protected const MAX_EVENTS = 20;

    protected const MARGIN = 18;

    protected const CORNER_RADIUS = 10;

    // QR Code configuration
    protected const QR_CODE_SIZE = 70;

    protected const QR_CODE_PADDING = 10;

    protected const QR_CODE_MARGIN = 2;

    // Header image configuration. The header runs edge to edge from the top of the canvas;
    // $headerHeight is everything above the content past the usual top MARGIN (the header,
    // and the profile image with its padding), which is what the designs offset by.
    protected const MAX_HEADER_HEIGHT = 200;

    protected int $headerHeight = 0;

    protected $headerImageResource = null;

    // Rendered height of the edge-to-edge header (0 without one): the band fitIntoFormat()
    // must not stretch into the letterbox, since it is picture rather than background.
    protected int $headerImageHeight = 0;

    /** A built header is drawn for its own height, so nothing of it is ever cropped. */
    private bool $wholeHeader = false;

    private ?int $automaticDate = null;

    // Profile image, centered below the header with padding above and below.
    protected const PROFILE_IMAGE_MAX_HEIGHT = 120;

    protected const PROFILE_IMAGE_MAX_WIDTH = 360;

    protected const PROFILE_IMAGE_PADDING = 24;

    protected $profileImageResource = null;

    protected int $profileImageWidth = 0;

    protected int $profileImageHeight = 0;

    // Footer configuration
    protected const FOOTER_HEIGHT = 70;

    protected const FOOTER_FONT_SIZE = 22;

    protected const FOOTER_LINE_GAP = 10;

    // Vertical gap between footer text band and the bottom-right branding watermark
    protected const FOOTER_BRANDING_CLEARANCE = 20;

    protected int $footerHeight = 0;

    // Header text band (rendered below the header image when both are present)
    protected const HEADER_TEXT_HEIGHT = 130;

    protected const HEADER_TEXT_FONT_SIZE_MAX = 36;

    protected const HEADER_TEXT_FONT_SIZE_MIN = 22;

    protected int $headerTextHeight = 0;

    protected string $headerTextParsed = '';

    protected array $footerTextLines = [];

    // Language and layout
    protected string $lang;

    protected bool $rtl;

    // Force English for dates and event details (keeps $lang/$rtl for fonts and layout)
    protected bool $forceEnglish = false;

    // Font configuration
    protected array $fonts = [];

    protected const DEFAULT_FONT_SIZE = 16;

    protected const DEFAULT_LINE_HEIGHT = 1.4;

    // Optional fixed social-media output formats (width, height in px). When one is
    // selected via the 'image_size' option the finished graphic is contain-scaled and
    // centered onto a canvas of these dimensions; 'auto'/null keeps the native size.
    protected const SOCIAL_FORMATS = [
        'square' => [1080, 1080],
        'portrait' => [1080, 1350],
        'story' => [1080, 1920],
        'landscape' => [1200, 630],
    ];

    // Design-specific dimensions
    protected int $totalWidth;

    protected int $totalHeight;

    // Direct registration option
    protected bool $directRegistration;

    // Options array for customization
    protected array $options = [];

    public function __construct(Role $role, Collection $events, bool $directRegistration = false, array $options = [])
    {
        // Check if GD extension is available
        if (! extension_loaded('gd')) {
            throw new \RuntimeException('GD extension is required to generate event graphics');
        }

        $this->role = $role;
        $this->events = $events->values();
        $this->directRegistration = $directRegistration;
        $this->options = $options;

        // Language code only affects RTL layout direction, not font selection
        // Fonts are automatically selected based on text content
        // As stored first: 'pt-PT' is a supported code and its lowercase is not.
        $this->lang = is_valid_language_code($role->language_code)
            ? $role->language_code
            : (is_valid_language_code(strtolower((string) $role->language_code)) ? strtolower($role->language_code) : 'en');

        // RTL layout is determined by role language (Hebrew/Arabic = RTL)
        $this->rtl = in_array($this->lang, ['ar', 'he'], true);

        // Force English only switches date locale and _en field access;
        // $lang/$rtl stay untouched so untranslated RTL strings keep the
        // correct fonts and the layout direction is unchanged.
        $this->forceEnglish = (bool) ($options['force_english'] ?? false);

        // Initialize fonts
        $this->initializeFonts();

        // Calculate dimensions based on design type
        $this->calculateDimensions();

        // Prepare header image and profile image (use totalWidth, add to totalHeight)
        $this->prepareHeaderImage();
        $this->prepareProfileImage();
        $this->reserveTopBand();

        // Prepare optional header text band (rendered below image if both present)
        $this->prepareHeaderText();

        // Prepare optional footer text band (clears branding watermark)
        $this->prepareFooter();

        // Create image
        $this->im = imagecreatetruecolor($this->totalWidth, $this->totalHeight);
        if (! $this->im) {
            throw new \RuntimeException('Failed to create image resource');
        }

        imagealphablending($this->im, true);
        imagesavealpha($this->im, true);

        $this->allocateColors();
    }

    public function __destruct()
    {
        if ($this->im) {
            imagedestroy($this->im);
        }
        if ($this->headerImageResource) {
            imagedestroy($this->headerImageResource);
        }
        if ($this->profileImageResource) {
            imagedestroy($this->profileImageResource);
        }
    }

    public function generate(): string
    {
        // Apply background based on role's style
        $this->applyBackground();

        // Render header image and profile image after background
        $this->renderHeaderImage();
        $this->renderProfileImage();

        // Render header text band (sits below header image, above events)
        $this->renderHeaderText();

        // Generate event layout based on design type
        $this->generateEventLayout();

        // Render footer after event layout
        $this->renderFooter();

        // Render branding watermark (hosted only)
        $this->renderBranding();

        // The border stands around the finished graphic, so it covers none of it
        $this->addBorder();

        // Optionally fit the finished graphic into a fixed social-media format
        if ($format = $this->resolveSocialFormat()) {
            $this->fitIntoFormat($format[0], $format[1]);
        }

        // Output the image
        ob_start();

        // Ensure PNG transparency is preserved
        imagepng($this->im, null, self::PNG_LEVEL, PNG_ALL_FILTERS);

        $imageData = ob_get_contents();
        ob_end_clean();

        return $imageData;
    }

    /** The color of the border (option 'border'), or null for a graphic without one. */
    protected function borderColor(): ?int
    {
        return match ($this->getOption('border')) {
            'black' => 0x000000,
            'white' => 0xFFFFFF,
            'accent' => $this->c['accent'],
            default => $this->chosenColor('border'),
        };
    }

    /** The color the dates were written in where none was chosen, as '#rrggbb' (the first one's, over a picture); null with no dates. */
    public function automaticDateColor(): ?string
    {
        return $this->automaticDate === null ? null : sprintf('#%06x', $this->automaticDate & 0xFFFFFF);
    }

    /** $color, the design's own for its dates, kept to be told to the page. */
    protected function automatic(int $color): int
    {
        $this->automaticDate ??= $color;

        return $color;
    }

    /** The color chosen for the dates (option 'date_color'), or null for the design's own. */
    protected function dateColor(): ?int
    {
        return $this->chosenColor('date_color');
    }

    private function chosenColor(string $option): ?int
    {
        $color = GraphicSettings::resolveColor($this->getOption($option));

        return $color === null ? null : (int) hexdec(substr($color, 1));
    }

    /** The band behind a date on its flyer, and the color the date is written in there. */
    protected function dateOnFlyer(int $x, int $y, int $width, int $height): int
    {
        if (($color = $this->dateColor()) !== null) {
            $this->shadeBehind($x, $y, $width + 1, $height + 1, $color, 0.6);

            return $color;
        }

        $band = imagecolorallocatealpha($this->im, 0, 0, 0, 50); // ~60% opacity
        imagefilledrectangle($this->im, $x, $y, $x + $width, $y + $height, $band);

        return $this->automatic($this->c['white']);
    }

    /**
     * Put black or white behind a date in a chosen color: the one that needs less to make the date
     * readable (4.5 to 1), and only as much of it as that takes. One of the two always does, for any
     * color there is. $least is the strength, 0 to 1, a band has whether the date needs it or not.
     */
    protected function shadeBehind(int $x, int $y, int $width, int $height, int $ink, float $least = 0.0): void
    {
        $grounds = [];
        for ($atY = max(0, $y); $atY < min($y + $height, imagesy($this->im)); $atY += 5) {
            for ($atX = max(0, $x); $atX < min($x + $width, imagesx($this->im)); $atX += 8) {
                $ground = imagecolorat($this->im, $atX, $atY) & 0xFFFFFF;
                $grounds[$ground] = $this->luminance($ground);
            }
        }
        if ($grounds === []) {
            return;
        }
        asort($grounds);
        $ink = $this->luminance($ink);
        // Black is asked about the lightest place, white about the darkest
        $black = $this->strengthNeeded((int) array_key_last($grounds), 0, $ink, $least);
        $white = $this->strengthNeeded((int) array_key_first($grounds), 255, $ink, $least);
        [$shade, $strength] = $black <= $white ? [0, $black] : [255, $white];
        if ($strength <= 0.0) {
            return;
        }

        $color = imagecolorallocatealpha($this->im, $shade, $shade, $shade, (int) round(127 * (1 - min(1.0, $strength))));
        imagefilledrectangle($this->im, $x, $y, $x + $width - 1, $y + $height - 1, $color);
    }

    /** How much of a shade (0 black, 255 white) over this ground an ink needs; 2 when all of it is not enough. */
    private function strengthNeeded(int $ground, int $shade, float $ink, float $least): float
    {
        // In the steps GD has, so what is worked out here is what is drawn
        for ($clear = (int) round(127 * (1 - $least)); $clear >= 0; $clear = $clear > 0 ? max(0, $clear - 6) : -1) {
            $strength = 1 - ($clear / 127);
            $mixed = 0;
            foreach ([16, 8, 0] as $channel) {
                $mixed |= (int) round((($ground >> $channel) & 0xFF) * (1 - $strength) + $shade * $strength) << $channel;
            }
            $under = $this->luminance($mixed);
            $contrast = $shade === 0 ? ($ink + 0.05) / ($under + 0.05) : ($under + 0.05) / ($ink + 0.05);
            if ($contrast >= 4.55) {
                return $strength;
            }
        }

        return 2.0;
    }

    /** WCAG's relative luminance of a color, 0 to 1. */
    protected function luminance(int $color): float
    {
        $channel = function (int $value): float {
            $value /= 255;

            return $value <= 0.03928 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
        };

        return 0.2126 * $channel(($color >> 16) & 0xFF) + 0.7152 * $channel(($color >> 8) & 0xFF) + 0.0722 * $channel($color & 0xFF);
    }

    /**
     * Put the border around the graphic, with a thinner line of it under the header image.
     */
    protected function addBorder(): void
    {
        if (($color = $this->borderColor()) === null) {
            return;
        }

        $line = max(4, (int) round($this->totalWidth * 0.0035));
        $border = $line * 2;
        $framed = imagecreatetruecolor($this->totalWidth + ($border * 2), $this->totalHeight + ($border * 2));
        if (! $framed) {
            return; // keep the graphic as it is
        }

        imagefilledrectangle($framed, 0, 0, imagesx($framed), imagesy($framed), $color);
        imagecopy($framed, $this->im, $border, $border, 0, 0, $this->totalWidth, $this->totalHeight);
        if ($this->headerImageHeight > 0) {
            $under = $border + $this->headerImageHeight;
            imagefilledrectangle($framed, $border, $under, imagesx($framed) - $border - 1, $under + $line - 1, $color);
        }

        imagedestroy($this->im);
        $this->im = $framed;
        $this->totalWidth += $border * 2;
        $this->totalHeight += $border * 2;
    }

    /**
     * Resolve the selected fixed output format from the 'image_size' option.
     * Returns [width, height] or null for 'auto'/null/unknown (native size).
     */
    protected function resolveSocialFormat(): ?array
    {
        $key = $this->getOption('image_size');

        return self::SOCIAL_FORMATS[$key] ?? null;
    }

    /**
     * Contain-scale the finished graphic and center it on a canvas of the given
     * target dimensions, filling the surrounding padding with the schedule's own
     * background so the letterbox blends seamlessly. The graphic is never distorted
     * or cropped.
     */
    protected function fitIntoFormat(int $targetWidth, int $targetHeight): void
    {
        $native = $this->im;
        $srcWidth = $this->totalWidth;
        $srcHeight = $this->totalHeight;

        $canvas = imagecreatetruecolor($targetWidth, $targetHeight);
        if (! $canvas) {
            return; // keep the native image on failure
        }

        imagealphablending($canvas, true);
        imagesavealpha($canvas, true);

        // Contain-scale (fit entirely inside the target, never distort) and center.
        $scale = min($targetWidth / $srcWidth, $targetHeight / $srcHeight);
        $drawWidth = max(1, (int) round($srcWidth * $scale));
        $drawHeight = max(1, (int) round($srcHeight * $scale));
        $dstX = (int) round(($targetWidth - $drawWidth) / 2);
        $dstY = (int) round(($targetHeight - $drawHeight) / 2);

        // Fill the letterbox padding by stretching the graphic's own edge pixels (its
        // outer MARGIN border is always pure background), so the pad continues the
        // schedule's gradient/solid/image backdrop with no seam. Re-painting the
        // background at the target size would misalign a gradient/image against the
        // baked-in one. With min-scale exactly one axis is padded, so only one branch
        // runs; the bands tile the full canvas, so no black shows. An edge-to-edge
        // header is picture, not background: the edge is read from the first row below
        // it, and beside it the pad is that row's flat colour (on a gradient, a close
        // match rather than a seamless one), so the picture is not smeared sideways.
        $bleed = min($this->headerImageHeight, $srcHeight - 1);
        if ($dstY > 0) {
            imagecopyresampled($canvas, $native, 0, 0, 0, $bleed, $targetWidth, $dstY, $srcWidth, 1);
            $below = $dstY + $drawHeight;
            imagecopyresampled($canvas, $native, 0, $below, 0, $srcHeight - 1, $targetWidth, $targetHeight - $below, $srcWidth, 1);
        }
        if ($dstX > 0) {
            imagecopyresampled($canvas, $native, 0, 0, 0, 0, $dstX, $targetHeight, 1, $srcHeight);
            $right = $dstX + $drawWidth;
            imagecopyresampled($canvas, $native, $right, 0, $srcWidth - 1, 0, $targetWidth - $right, $targetHeight, 1, $srcHeight);
            if ($bleed > 0) {
                $band = (int) ceil($bleed * $scale);
                imagecopyresampled($canvas, $native, 0, $dstY, 0, $bleed, $dstX, $band, 1, 1);
                imagecopyresampled($canvas, $native, $right, $dstY, $srcWidth - 1, $bleed, $targetWidth - $right, $band, 1, 1);
            }
        }

        // Draw the graphic itself, centered.
        imagecopyresampled(
            $canvas, $native,
            $dstX, $dstY, 0, 0,
            $drawWidth, $drawHeight,
            $srcWidth, $srcHeight
        );

        $this->im = $canvas;
        $this->totalWidth = $targetWidth;
        $this->totalHeight = $targetHeight;

        imagedestroy($native);
        // $this->im now points at $canvas and is freed in __destruct().
    }

    // Abstract methods that must be implemented by design classes
    abstract protected function calculateDimensions(): void;

    abstract protected function generateEventLayout(): void;

    // Common getter methods
    public function getWidth(): int
    {
        return $this->totalWidth;
    }

    public function getHeight(): int
    {
        return $this->totalHeight;
    }

    public function getEventCount(): int
    {
        return $this->events->count();
    }

    /**
     * Get an option value with optional default
     */
    protected function getOption(string $key, $default = null)
    {
        return $this->options[$key] ?? $default;
    }

    /**
     * Locale for dates and other generated content on the graphic
     */
    protected function contentLocale(): string
    {
        return $this->forceEnglish ? 'en' : $this->lang;
    }

    /**
     * Prepare header image - fetch and measure before canvas creation.
     * The header runs the full width of the canvas with no padding around it;
     * reserveTopBand() adds the space it takes to totalHeight.
     */
    protected function prepareHeaderImage(): void
    {
        // One built on the page (HeaderDesign): the editor's own drawing, whole, at this width.
        if ($design = $this->getOption('header_design')) {
            $words = fn (string $text) => EventTextGenerator::parseScheduleVariables($this->role, $text, $this->events, $this->forceEnglish);
            $this->headerImageResource = (new HeaderDrawing($design, $words))->image();
            $this->headerImageHeight = max(1, (int) round($this->totalWidth * $design['height']));
            $this->wholeHeader = true;

            return;
        }

        $headerUrl = $this->getOption('header_image_url');
        if (empty($headerUrl)) {
            return;
        }

        // Build full URL/path for the image
        if (! filter_var($headerUrl, FILTER_VALIDATE_URL)) {
            $headerUrl = StoredFiles::diskUrl($headerUrl);
        }

        // Fetch and measure (own-host assets are read from local disk; external
        // URLs are validated + IP-pinned via SafeFetch::safeFetch).
        $imageData = $this->fetchImageData($headerUrl);
        if (! $imageData) {
            return;
        }

        $this->headerImageResource = $this->safeImageCreateFromString($imageData);
        if (! $this->headerImageResource) {
            return;
        }

        // Full width, aspect ratio kept, capped at the max height (renderHeaderImage()
        // crops a taller picture rather than squashing it).
        $srcWidth = imagesx($this->headerImageResource);
        $srcHeight = imagesy($this->headerImageResource);

        $this->headerImageHeight = max(1, min((int) ($srcHeight * $this->totalWidth / $srcWidth), $this->maxHeaderHeight()));
    }

    /** How tall the header may be drawn before it is cropped. */
    protected function maxHeaderHeight(): int
    {
        return self::MAX_HEADER_HEIGHT;
    }

    /** Whether each flyer carries the code that opens its event's page (option 'qr_codes', on unless switched off). */
    protected function drawsQrCodes(): bool
    {
        return (bool) $this->getOption('qr_codes', true);
    }

    /**
     * Render header image onto the canvas, edge to edge from the top. A picture taller
     * than the cap is cropped around its middle, never squashed.
     */
    protected function renderHeaderImage(): void
    {
        if (! $this->headerImageResource) {
            return;
        }

        $srcWidth = imagesx($this->headerImageResource);
        $srcHeight = imagesy($this->headerImageResource);

        // Under the cap the whole picture is used; over it, the middle band that fills the cap.
        $cropHeight = $this->wholeHeader || (int) ($srcHeight * $this->totalWidth / $srcWidth) <= $this->maxHeaderHeight()
            ? $srcHeight
            : min($srcHeight, max(1, (int) round($this->headerImageHeight * $srcWidth / $this->totalWidth)));
        $srcY = (int) (($srcHeight - $cropHeight) / 2);

        imagecopyresampled(
            $this->im, $this->headerImageResource,
            0, 0, 0, $srcY,
            $this->totalWidth, $this->headerImageHeight,
            $srcWidth, $cropHeight
        );

        imagedestroy($this->headerImageResource);
        $this->headerImageResource = null;
    }

    /**
     * Prepare the schedule's profile image (option 'profile_image'), fetched and measured
     * before canvas creation. It is contain-scaled, so a wide logo keeps its shape.
     */
    protected function prepareProfileImage(): void
    {
        if (! $this->getOption('profile_image')) {
            return;
        }

        $url = $this->role->getProfileImageUrl(ImageUtils::VARIANT_WIDTH);
        if ($url === '') {
            return;
        }

        $imageData = $this->fetchImageData($url);
        if (! $imageData) {
            return;
        }

        $this->profileImageResource = $this->safeImageCreateFromString($imageData);
        if (! $this->profileImageResource) {
            return;
        }

        $srcWidth = imagesx($this->profileImageResource);
        $srcHeight = imagesy($this->profileImageResource);
        $maxWidth = min(self::PROFILE_IMAGE_MAX_WIDTH, $this->totalWidth - (self::MARGIN * 2));
        $scale = min($maxWidth / $srcWidth, self::PROFILE_IMAGE_MAX_HEIGHT / $srcHeight);

        $this->profileImageWidth = max(1, (int) round($srcWidth * $scale));
        $this->profileImageHeight = max(1, (int) round($srcHeight * $scale));
    }

    /**
     * Render the profile image, centered, below the header (or at the top without one).
     */
    protected function renderProfileImage(): void
    {
        if (! $this->profileImageResource) {
            return;
        }

        imagecopyresampled(
            $this->im, $this->profileImageResource,
            (int) (($this->totalWidth - $this->profileImageWidth) / 2), $this->headerImageHeight + self::PROFILE_IMAGE_PADDING,
            0, 0,
            $this->profileImageWidth, $this->profileImageHeight,
            imagesx($this->profileImageResource), imagesy($this->profileImageResource)
        );

        imagedestroy($this->profileImageResource);
        $this->profileImageResource = null;
    }

    /**
     * Reserve the space the header and profile image take above the content. The content
     * starts at MARGIN + headerHeight: past the header, the usual top margin follows it,
     * and a profile image brings its own padding above and below instead.
     */
    protected function reserveTopBand(): void
    {
        $top = $this->headerImageHeight;
        $top += $this->profileImageResource
            ? (self::PROFILE_IMAGE_PADDING * 2) + $this->profileImageHeight
            : self::MARGIN;

        $this->headerHeight = $top - self::MARGIN;
        $this->totalHeight += $this->headerHeight;
    }

    /**
     * Prepare optional header text band - parses tokens and reserves vertical space
     * below the header image (or at the top of the canvas if no image is set).
     */
    protected function prepareHeaderText(): void
    {
        $raw = trim((string) $this->getOption('header_text', ''));
        if ($raw === '') {
            return;
        }

        $this->headerTextParsed = EventTextGenerator::parseScheduleVariables($this->role, $raw, $this->events, $this->forceEnglish);

        if ($this->headerTextParsed === '') {
            return;
        }

        $this->headerTextHeight = self::HEADER_TEXT_HEIGHT;
        $this->totalHeight += $this->headerTextHeight;
    }

    /**
     * Prepare optional footer text band - parses tokens (incl. {first_event_date} /
     * {last_event_date}) and reserves vertical space above the branding watermark.
     */
    protected function prepareFooter(): void
    {
        $raw = trim((string) $this->getOption('footer_text', ''));
        if ($raw === '') {
            return;
        }

        $parsed = EventTextGenerator::parseScheduleVariables($this->role, $raw, $this->events, $this->forceEnglish);

        if ($parsed === '') {
            return;
        }

        // Normalize line breaks, cap at 2 lines, drop empties
        $lines = preg_split('/\r?\n/', $parsed);
        $lines = array_values(array_filter(array_map('trim', $lines), fn ($l) => $l !== ''));
        $lines = array_slice($lines, 0, 2);

        if (empty($lines)) {
            return;
        }

        $this->footerTextLines = $lines;

        $band = self::FOOTER_HEIGHT;
        if (count($lines) > 1) {
            $band += self::FOOTER_FONT_SIZE + self::FOOTER_LINE_GAP;
        }

        $this->footerHeight = $band;
        $this->totalHeight += $band + self::FOOTER_BRANDING_CLEARANCE;
    }

    /**
     * Render the header text band, horizontally centered, vertically centered
     * inside the reserved band. Auto-shrinks font size to fit canvas width.
     */
    protected function renderHeaderText(): void
    {
        if ($this->headerTextHeight === 0 || $this->headerTextParsed === '') {
            return;
        }

        $text = $this->sanitizeText($this->headerTextParsed);
        $maxWidth = $this->totalWidth - (self::MARGIN * 2);

        $fontPath = $this->getSmartFontPath($text, 'bold');

        // Auto-shrink to fit
        $fontSize = self::HEADER_TEXT_FONT_SIZE_MAX;
        while ($fontSize > self::HEADER_TEXT_FONT_SIZE_MIN && $this->getTextWidth($text, $fontSize, $fontPath) > $maxWidth) {
            $fontSize--;
        }

        // If still too wide at the minimum, truncate with ellipsis
        if ($this->getTextWidth($text, $fontSize, $fontPath) > $maxWidth) {
            while (mb_strlen($text) > 1 && $this->getTextWidth($text.'…', $fontSize, $fontPath) > $maxWidth) {
                $text = mb_substr($text, 0, -1);
            }
            $text = $text.'…';
        }

        $textWidth = $this->getTextWidth($text, $fontSize, $fontPath);
        $textHeight = $this->getTextHeight($text, $fontSize, $fontPath);

        // Band sits directly below the header image (or below the top margin if no image).
        // addText() treats $y as the TOP of the text box (it adds textHeight internally to
        // reach the baseline), so center the text-box vertically inside the reserved band.
        $bandTop = self::MARGIN + $this->headerHeight;
        $x = (int) (($this->totalWidth - $textWidth) / 2);
        $y = (int) ($bandTop + ($this->headerTextHeight - $textHeight) / 2);

        $this->addText($text, $x, $y, $fontSize, $this->c['font'], 'bold');
    }

    /**
     * Render footer text band above the branding watermark.
     * Uses a softer color (alpha ~38, ~70% opacity) so it feels secondary to the events.
     */
    protected function renderFooter(): void
    {
        if ($this->footerHeight === 0 || empty($this->footerTextLines)) {
            return;
        }

        $fontSize = self::FOOTER_FONT_SIZE;

        // Slightly softened version of the role's font color so the footer
        // stays a touch quieter than the events themselves.
        $base = $this->c['font'];
        $r = ($base >> 16) & 0xFF;
        $g = ($base >> 8) & 0xFF;
        $b = $base & 0xFF;
        $softColor = imagecolorallocatealpha($this->im, $r, $g, $b, 20); // ~84% opacity

        $bandTop = $this->totalHeight - self::FOOTER_BRANDING_CLEARANCE - $this->footerHeight;
        $lineCount = count($this->footerTextLines);
        $lineHeight = $fontSize + self::FOOTER_LINE_GAP;
        $totalTextHeight = ($lineCount * $fontSize) + (($lineCount - 1) * self::FOOTER_LINE_GAP);
        // addText() treats $y as the TOP of the text box, so pass the top of the centered block.
        $startY = (int) ($bandTop + ($this->footerHeight - $totalTextHeight) / 2);

        foreach ($this->footerTextLines as $i => $line) {
            $line = $this->sanitizeText($line);
            $fontPath = $this->getSmartFontPath($line, 'bold');
            $textWidth = $this->getTextWidth($line, $fontSize, $fontPath);
            $x = (int) (($this->totalWidth - $textWidth) / 2);
            $y = $startY + ($i * $lineHeight);

            $this->addText($line, $x, $y, $fontSize, $softColor, 'bold');
        }
    }

    /** How far the credit stands from the corner. */
    protected function brandingPadding(): int
    {
        return 10;
    }

    /**
     * Render subtle "eventschedule.com" branding watermark (hosted only)
     */
    protected function renderBranding(): void
    {
        if (! config('app.hosted')) {
            return;
        }

        $text = 'eventschedule.com';
        $fontSize = 10;
        $font = $this->fonts['en']['regular'];
        $padding = $this->brandingPadding();

        // Measure text dimensions
        $bbox = imagettfbbox($fontSize, 0, $font, $text);
        $textWidth = abs($bbox[2] - $bbox[0]);
        $textHeight = abs($bbox[7] - $bbox[1]);

        // Position: bottom-right corner
        $x = $this->totalWidth - $textWidth - $padding;
        $y = $this->totalHeight - $padding;

        // Sample background color at watermark position to determine contrast
        $sampleX = min(max($x, 0), $this->totalWidth - 1);
        $sampleY = min(max($y - $textHeight, 0), $this->totalHeight - 1);
        $rgb = imagecolorat($this->im, $sampleX, $sampleY);
        $r = ($rgb >> 16) & 0xFF;
        $g = ($rgb >> 8) & 0xFF;
        $b = $rgb & 0xFF;

        // ITU-R BT.601 perceived brightness
        $brightness = (0.299 * $r) + (0.587 * $g) + (0.114 * $b);

        // Alpha 50 = ~60% transparency (0=opaque, 127=fully transparent)
        if ($brightness > 128) {
            $color = imagecolorallocatealpha($this->im, 100, 100, 100, 50);
        } else {
            $color = imagecolorallocatealpha($this->im, 200, 200, 200, 50);
        }

        imagettftext($this->im, $fontSize, 0, $x, $y, $color, $font, $text);
    }

    /**
     * Get the URL for the event request page
     */
    protected function getFooterRequestUrl(): string
    {
        if ($domain = (new ScheduleUrls($this->role))->handedOutCustomDomain()) {
            $url = $domain.'/request';
        } else {
            $url = route('role.request', ['subdomain' => $this->role->subdomain]);
        }

        return preg_replace('#^https?://#', '', $url);
    }

    /**
     * Initialize TTF fonts for different languages
     */
    protected function initializeFonts(): void
    {
        // Use absolute paths to avoid Laravel helper function issues
        $possiblePaths = [
            __DIR__.'/../../../resources/fonts',
            dirname(__DIR__, 3).'/resources/fonts',
            dirname(dirname(dirname(__DIR__))).'/resources/fonts',
        ];

        $fontsPath = null;
        foreach ($possiblePaths as $path) {
            if (is_dir($path) && file_exists($path.'/NotoSans-Regular.ttf')) {
                $fontsPath = $path;
                break;
            }
        }

        if (! $fontsPath) {
            // Final fallback: use current directory relative path
            $fontsPath = __DIR__.'/../../../resources/fonts';
        }

        // Default fonts for English and other languages
        $this->fonts['en'] = [
            'regular' => $fontsPath.'/NotoSans-Regular.ttf',
            'bold' => $fontsPath.'/NotoSans-Bold.ttf',
        ];

        // Hebrew fonts
        $this->fonts['he'] = [
            'regular' => $fontsPath.'/NotoSansHebrew-Regular.ttf',
            'bold' => $fontsPath.'/NotoSansHebrew-Bold.ttf',
        ];

        // Arabic fonts
        $this->fonts['ar'] = [
            'regular' => $fontsPath.'/NotoSansArabic-Regular.ttf',
            'bold' => $fontsPath.'/NotoSansArabic-Bold.ttf',
        ];

        // Verify font files exist and are readable
        foreach ($this->fonts as $lang => $fontSet) {
            foreach ($fontSet as $weight => $path) {
                if (! file_exists($path) || ! is_readable($path)) {
                    // Fallback to default fonts if specific language fonts don't exist
                    if (isset($this->fonts['en'][$weight])) {
                        $this->fonts[$lang][$weight] = $this->fonts['en']['regular'];
                    }
                }
            }
        }
    }

    /**
     * The font of a line that is all in one script. A line with any Hebrew or Arabic in it is drawn
     * and measured in pieces, each in its own font (linePieces()).
     */
    protected function getSmartFontPath(string $text, string $weight = 'regular'): string
    {
        return $this->getFontPathForLanguage($this->containsRTLCharacters($text) ? $this->lang : 'en', $weight);
    }

    /**
     * A line with Hebrew or Arabic in it, in the order it is drawn: each piece's text and font.
     *
     * @return array<int, array{0: string, 1: string}>
     */
    protected function linePieces(string $text, string $weight): array
    {
        $languages = ['latin' => 'en', 'hebrew' => 'he', 'arabic' => 'ar'];

        return array_map(
            fn (array $piece) => [$piece[0], $this->getFontPathForLanguage($languages[$piece[1]], $weight)],
            VisualText::pieces($text)
        );
    }

    /**
     * Replace problematic characters that don't render well in certain fonts
     */
    protected function sanitizeText(string $text): string
    {
        // Replace em dashes (—) with regular dashes (-)
        $text = str_replace(['—', '–', '−'], '-', $text);

        return $text;
    }

    /**
     * Add text with TTF font support. $y is the TOP of the text; $x is its left edge, or its right
     * one with $isRtl. A line that holds any Hebrew or Arabic is drawn piece by piece.
     */
    protected function addText(string $text, int $x, int $y, int $fontSize, int $color, string $weight = 'regular', ?bool $isRtl = null): void
    {
        $text = $this->sanitizeText($text);
        if ($text === '') {
            return;
        }

        $fontPath = $this->getSmartFontPath($text, $weight);

        // If TTF fonts are not available, fall back to GD built-in fonts
        if (! file_exists($fontPath) || ! is_readable($fontPath) || ! function_exists('imagettftext')) {
            $this->addTextWithGDFonts($text, $x, $y, $fontSize, $color, (bool) $isRtl);

            return;
        }

        $baseline = $y + $this->getTextHeight($text, $fontSize, $fontPath);
        if ($isRtl) {
            $x -= $this->getTextWidth($text, $fontSize, $fontPath);
        }

        $pieces = $this->containsRTLCharacters($text) ? $this->linePieces($text, $weight) : [[$text, $fontPath]];
        foreach ($pieces as [$piece, $font]) {
            imagettftext($this->im, $fontSize, 0, $x, $baseline, $color, $font, $piece);
            $x += $this->getTextWidth($piece, $fontSize, $font, false);
        }
    }

    /**
     * Add text using GD built-in fonts (fallback)
     */
    protected function addTextWithGDFonts(string $text, int $x, int $y, int $fontSize, int $color, bool $isRtl): void
    {
        // Convert font size to GD font constant
        $gdFont = $this->getGDFontConstant($fontSize);

        // Get text dimensions
        $textWidth = imagefontwidth($gdFont) * strlen($text);
        $textHeight = imagefontheight($gdFont);

        // Adjust position for RTL text
        if ($isRtl) {
            $x = $x - $textWidth;
        }

        // Add text with GD font
        imagestring($this->im, $gdFont, $x, $y, $text, $color);
    }

    /**
     * Convert font size to GD font constant
     */
    protected function getGDFontConstant(int $fontSize): int
    {
        // Map font sizes to GD font constants
        if ($fontSize <= 8) {
            return 1;
        }
        if ($fontSize <= 12) {
            return 2;
        }
        if ($fontSize <= 16) {
            return 3;
        }
        if ($fontSize <= 20) {
            return 4;
        }

        return 5; // Largest GD font
    }

    /**
     * How wide a line is. One with Hebrew or Arabic in it is measured as it is drawn, in pieces;
     * $inPieces is false for one of those pieces, already in its order and with its own font.
     */
    protected function getTextWidth(string $text, int $fontSize, string $fontPath, bool $inPieces = true): int
    {
        if ($inPieces && $this->containsRTLCharacters($text)) {
            return array_sum(array_map(
                fn (array $piece) => $this->getTextWidth($piece[0], $fontSize, $piece[1], false),
                $this->linePieces($text, $this->weightOf($fontPath))
            ));
        }

        if (function_exists('imagettfbbox') && file_exists($fontPath)) {
            $bbox = imagettfbbox($fontSize, 0, $fontPath, $text);
            if ($bbox !== false) {
                return $bbox[4] - $bbox[0];
            }
        }

        // Fallback to GD fonts
        $gdFont = $this->getGDFontConstant($fontSize);

        return imagefontwidth($gdFont) * strlen($text);
    }

    private function weightOf(string $fontPath): string
    {
        return str_contains(basename($fontPath), 'Bold') ? 'bold' : 'regular';
    }

    /**
     * Get the left offset of text bounding box (bbox[0])
     * This offset needs to be subtracted when centering text
     */
    protected function getTextLeftOffset(string $text, int $fontSize, string $fontPath): int
    {
        if ($this->containsRTLCharacters($text)) {
            [$text, $fontPath] = $this->linePieces($text, $this->weightOf($fontPath))[0];
        }

        if (function_exists('imagettfbbox') && file_exists($fontPath)) {
            $bbox = imagettfbbox($fontSize, 0, $fontPath, $text);
            if ($bbox !== false) {
                return $bbox[0];
            }
        }

        return 0;
    }

    /**
     * Get text height for a given font and size: of its tallest and lowest pieces, for a line of several.
     */
    protected function getTextHeight(string $text, int $fontSize, string $fontPath): int
    {
        if (function_exists('imagettfbbox') && file_exists($fontPath)) {
            $pieces = $this->containsRTLCharacters($text) ? $this->linePieces($text, $this->weightOf($fontPath)) : [[$text, $fontPath]];
            $boxes = array_filter(array_map(fn (array $piece) => imagettfbbox($fontSize, 0, $piece[1], $piece[0]), $pieces));
            if ($boxes) {
                return max(array_column($boxes, 1)) - min(array_column($boxes, 7));
            }
        }

        // Fallback to GD fonts
        $gdFont = $this->getGDFontConstant($fontSize);

        return imagefontheight($gdFont);
    }

    /**
     * Check if TTF fonts are available
     */
    protected function isTTFAvailable(): bool
    {
        return function_exists('imagettfbbox') && function_exists('imagettftext');
    }

    /**
     * Test if a specific font file is working correctly
     */
    protected function testFontFile(string $fontPath): bool
    {
        if (! file_exists($fontPath) || ! is_readable($fontPath)) {
            return false;
        }

        if (! function_exists('imagettfbbox')) {
            return false;
        }

        // Test with a simple character
        $bbox = imagettfbbox(12, 0, $fontPath, 'A');

        return $bbox !== false;
    }

    /**
     * Get font debugging information
     */
    public function getFontDebugInfo(): array
    {
        $info = [
            'language' => $this->lang,
            'rtl' => $this->rtl,
            'ttf_available' => $this->isTTFAvailable(),
            'fonts' => [],
        ];

        foreach ($this->fonts as $lang => $fontSet) {
            $info['fonts'][$lang] = [];
            foreach ($fontSet as $weight => $path) {
                $info['fonts'][$lang][$weight] = [
                    'path' => $path,
                    'exists' => file_exists($path),
                    'readable' => is_readable($path),
                    'working' => $this->testFontFile($path),
                ];
            }
        }

        return $info;
    }

    protected function allocateColors(): void
    {
        $this->c = [
            'white' => imagecolorallocate($this->im, 255, 255, 255),
            'black' => imagecolorallocate($this->im, 0, 0, 0),
            'gray' => imagecolorallocate($this->im, 128, 128, 128),
            'lightGray' => imagecolorallocate($this->im, 200, 200, 200),
            'darkGray' => imagecolorallocate($this->im, 64, 64, 64),
            'accent' => $this->hexToColor($this->role->accent_color ?? '#000000'),
            'font' => $this->hexToColor($this->role->font_color ?? '#000000'),
        ];
    }

    protected function applyBackground(): void
    {
        switch ($this->role->background) {
            case 'gradient':
                $this->applyGradientBackground();
                break;
            case 'solid':
                $this->applySolidBackground();
                break;
            case 'image':
                $this->applyImageBackground();
                break;
            case 'aurora':
                $this->applyAuroraBackground();
                break;
            default:
                // Default to a subtle gradient
                $this->applyDefaultBackground();
                break;
        }
    }

    /**
     * Aurora is drawn by the browser and moves, so a picture takes its two strongest lights as a
     * plain gradient: the same colours a visitor sees, in light mode.
     */
    protected function applyAuroraBackground(): void
    {
        [$top, $bottom] = Aurora::for($this->role)->graphicColors();

        $topColor = $this->hexToColor($top);
        $bottomColor = $this->hexToColor($bottom);
        $from = imagecolorsforindex($this->im, $topColor);
        $to = imagecolorsforindex($this->im, $bottomColor);
        $height = imagesy($this->im);

        for ($y = 0; $y < $height; $y++) {
            $ratio = $y / $height;
            $color = imagecolorallocate(
                $this->im,
                (int) ((1 - $ratio) * $from['red'] + $ratio * $to['red']),
                (int) ((1 - $ratio) * $from['green'] + $ratio * $to['green']),
                (int) ((1 - $ratio) * $from['blue'] + $ratio * $to['blue'])
            );

            if ($color !== false) {
                imageline($this->im, 0, $y, imagesx($this->im), $y, $color);
            }
        }
    }

    protected function applyGradientBackground(): void
    {
        $colors = explode(',', $this->role->background_colors ?? '#f0f0f0,#e0e0e0');

        // Validate and sanitize colors
        $color1 = $this->validateHexColor($colors[0] ?? '#f0f0f0');
        $color2 = $this->validateHexColor($colors[1] ?? $colors[0]);

        $color1Resource = $this->hexToColor($color1);
        $color2Resource = $this->hexToColor($color2);

        $rotation = $this->role->background_rotation ?? 0;

        // Simple gradient implementation
        for ($y = 0; $y < imagesy($this->im); $y++) {
            $ratio = $y / imagesy($this->im);
            $r = (int) ((1 - $ratio) * imagecolorsforindex($this->im, $color1Resource)['red'] + $ratio * imagecolorsforindex($this->im, $color2Resource)['red']);
            $g = (int) ((1 - $ratio) * imagecolorsforindex($this->im, $color1Resource)['green'] + $ratio * imagecolorsforindex($this->im, $color2Resource)['green']);
            $b = (int) ((1 - $ratio) * imagecolorsforindex($this->im, $color1Resource)['blue'] + $ratio * imagecolorsforindex($this->im, $color2Resource)['blue']);
            $color = imagecolorallocate($this->im, $r, $g, $b);

            if ($color !== false) {
                imageline($this->im, 0, $y, imagesx($this->im), $y, $color);
            }
        }
    }

    protected function applySolidBackground(): void
    {
        $bgColor = $this->hexToColor($this->role->background_color ?? '#ffffff');
        imagefill($this->im, 0, 0, $bgColor);
    }

    protected function applyImageBackground(): void
    {
        $bgColor = $this->hexToColor('#f0f0f0'); // Fallback color
        imagefill($this->im, 0, 0, $bgColor);

        // Try to load background image - handle both local and custom URLs
        if ($this->role->background_image) {
            // First try local background image from backgrounds folder
            $imagePath = public_path('images/backgrounds/'.$this->role->background_image.'.png');
            if (file_exists($imagePath)) {
                $bgImage = imagecreatefrompng($imagePath);
                if ($bgImage) {
                    // Resize and apply background image
                    $this->applyResizedBackground($bgImage);
                    imagedestroy($bgImage);

                    return;
                }
            }
        }

        // If no local image or it failed to load, try custom background image URL
        if ($this->role->background_image_url) {
            $this->applyCustomBackgroundImage();
        }
    }

    protected function applyDefaultBackground(): void
    {
        $bgColor = $this->hexToColor('#f8f9fa');
        imagefill($this->im, 0, 0, $bgColor);
    }

    /** How much of the schedule's background picture shows, in percent. */
    protected function backgroundStrength(): int
    {
        return 50;
    }

    protected function applyResizedBackground($bgImage): void
    {
        $bgWidth = imagesx($bgImage);
        $bgHeight = imagesy($bgImage);
        $targetWidth = imagesx($this->im);
        $targetHeight = imagesy($this->im);

        // Scale to cover the entire area
        $scale = max($targetWidth / $bgWidth, $targetHeight / $bgHeight);
        $newWidth = (int) ($bgWidth * $scale);
        $newHeight = (int) ($bgHeight * $scale);

        // Center the image (these can be negative for cropping)
        $x = (int) (($targetWidth - $newWidth) / 2);
        $y = (int) (($targetHeight - $newHeight) / 2);

        // Create temp image at CANVAS SIZE (not scaled background size) to avoid memory issues
        $tempImage = imagecreatetruecolor($targetWidth, $targetHeight);
        if ($tempImage) {
            // Enable alpha blending
            imagealphablending($tempImage, false);
            imagesavealpha($tempImage, true);

            // Create a transparent background
            $transparent = imagecolorallocatealpha($tempImage, 0, 0, 0, 127);
            imagefill($tempImage, 0, 0, $transparent);

            // Calculate source region to sample from the background image
            // We need to figure out which portion of the source maps to the visible canvas
            if ($x < 0) {
                // Background is wider than canvas - crop horizontally
                $srcX = (int) ((-$x) / $scale);
                $srcWidth = (int) ($targetWidth / $scale);
                $dstX = 0;
                $dstWidth = $targetWidth;
            } else {
                // Background fits within canvas width
                $srcX = 0;
                $srcWidth = $bgWidth;
                $dstX = $x;
                $dstWidth = $newWidth;
            }

            if ($y < 0) {
                // Background is taller than canvas - crop vertically
                $srcY = (int) ((-$y) / $scale);
                $srcHeight = (int) ($targetHeight / $scale);
                $dstY = 0;
                $dstHeight = $targetHeight;
            } else {
                // Background fits within canvas height
                $srcY = 0;
                $srcHeight = $bgHeight;
                $dstY = $y;
                $dstHeight = $newHeight;
            }

            // Resample directly to temp image at canvas size
            imagecopyresampled(
                $tempImage, $bgImage,
                $dstX, $dstY,
                $srcX, $srcY,
                $dstWidth, $dstHeight,
                $srcWidth, $srcHeight
            );

            // Blend with the plain color underneath
            imagecopymerge($this->im, $tempImage, 0, 0, 0, 0, $targetWidth, $targetHeight, $this->backgroundStrength());

            // Clean up temp image
            imagedestroy($tempImage);
        } else {
            // Fallback: render directly without transparency effect
            imagecopyresampled(
                $this->im, $bgImage,
                $x, $y, 0, 0,
                $newWidth, $newHeight,
                $bgWidth, $bgHeight
            );
        }
    }

    protected function applyCustomBackgroundImage(): void
    {
        try {
            $imageData = null;

            // Handle both local and remote images
            if (filter_var($this->role->background_image_url, FILTER_VALIDATE_URL)) {
                // Remote image - fetch SSRF-safely (own-host assets are read from
                // local disk; external URLs are validated + IP-pinned).
                $imageData = $this->fetchImageData($this->role->background_image_url);
                if ($imageData === false) {
                    return;
                }
            } else {
                // Local file path
                $imagePath = $this->role->background_image_url;
                if (file_exists($imagePath)) {
                    $imageData = file_get_contents($imagePath);
                } else {
                    return;
                }
            }

            if ($imageData) {
                $bgImage = $this->safeImageCreateFromString($imageData);
                if ($bgImage) {
                    // Resize and apply background image
                    $this->applyResizedBackground($bgImage);
                    imagedestroy($bgImage);
                }
            }
        } catch (\Exception $e) {
            // Error applying custom background image
        }
    }

    protected function isValidImageUrl(string $url): bool
    {
        if (empty($url)) {
            return false;
        }

        // Check if it's a valid URL
        if (filter_var($url, FILTER_VALIDATE_URL)) {
            return true;
        }

        // Check if it's a local path - try different variations
        $possiblePaths = [
            public_path($url),
            public_path('storage/'.$url),
            public_path('images/'.$url),
            $url, // Try as absolute path
        ];

        foreach ($possiblePaths as $path) {
            if (file_exists($path)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Safely decode an image from a binary string.
     *
     * Refuses images that won't fit in the available memory budget. On platforms
     * where memory_limit is locked via php_admin_value (e.g. DigitalOcean App
     * Platform), ini_set silently fails — so we verify the bump took effect and
     * refuse the decode if not. Returns false on any problem so callers fall
     * through to their placeholder paths.
     */
    protected function safeImageCreateFromString(string $imageData): \GdImage|false
    {
        $info = @getimagesizefromstring($imageData);
        if ($info === false || empty($info[0]) || empty($info[1])) {
            return false;
        }

        $width = (int) $info[0];
        $height = (int) $info[1];

        // The estimate, the bump and the verify-it-took re-read all live in ImageUtils now, so
        // this method and the thumbnail pipeline cannot drift apart. Graphic generation keeps its
        // own, more generous ceiling: it runs one image per request rather than thousands in a
        // long-lived worker, and its output is the whole point of the request.
        //
        // Logged because this is the one path the shared helper made STRICTER. The old code
        // applied no pixel ceiling at all: on a box with a generous memory_limit the budget block
        // was skipped entirely and any size decoded, so a 648MB background on a 512MB container
        // was an OOM waiting to happen rather than a refusal. Refusing is right, but every caller
        // here falls through to a placeholder, so without this line the graphic just quietly
        // renders without its background.
        if (! ImageUtils::canDecodePixels($width * $height, 512 * 1024 * 1024, floorPixels: 0)) {
            Log::info('safeImageCreateFromString refused a '.$width.'x'.$height
                .' image: past the decode budget for this process');

            return false;
        }

        return @imagecreatefromstring($imageData) ?: false;
    }

    /**
     * Whether a remote image URL is safe to fetch. Selfhosted installs may
     * legitimately reference images on their own (possibly internal) hosts, so
     * SSRF blocking is enforced in hosted mode only (mirrors SendWebhook).
     */
    /**
     * Fetch image bytes for graphic generation, SSRF-safely and without a needless
     * self-HTTP round-trip. The URL is almost always one of this app's own assets:
     * the flyer/profile/background accessors render stored paths as a local
     * /storage URL, a /images/demo URL, or our own CDN URL. Own-host URLs (and bare
     * relative paths) are read straight from local disk - which also means a
     * selfhost whose APP_URL is a private/LAN address keeps working. Anything that
     * is a genuinely external URL is fetched via SafeFetch::safeFetch (validated +
     * IP-pinned + redirect-revalidated, http/https only). Returns binary data or
     * false.
     */
    protected function fetchImageData(string $url, int $timeout = 30): string|false
    {
        if ($url === '') {
            return false;
        }

        // Bare relative path (not a URL): read from local disk.
        if (! filter_var($url, FILTER_VALIDATE_URL)) {
            return $this->readLocalImageData($url);
        }

        // Full URL pointing at this app's own host: read the underlying file from
        // local disk rather than HTTP-fetching ourselves.
        $appHost = parse_url((string) config('app.url'), PHP_URL_HOST);
        $urlHost = parse_url($url, PHP_URL_HOST);
        if ($appHost && $urlHost && strcasecmp($appHost, $urlHost) === 0) {
            $local = $this->readLocalImageData((string) parse_url($url, PHP_URL_PATH));
            if ($local !== false) {
                return $local;
            }
        }

        // External URL (or own asset not found on disk): SSRF-safe fetch.
        return SafeFetch::safeFetch($url, $timeout) ?: false;
    }

    /**
     * Read an image from the local public/storage disk, trying the same path
     * variations the design subclasses use for local images. Returns binary data
     * or false.
     */
    protected function readLocalImageData(string $path): string|false
    {
        $path = ltrim($path, '/');
        if ($path === '') {
            return false;
        }

        $candidates = [
            public_path($path),
            public_path('storage/'.$path),
            public_path('images/'.$path),
            storage_path('app/public/'.$path),
            $path,
        ];

        foreach ($candidates as $candidate) {
            if (is_file($candidate)) {
                $data = @file_get_contents($candidate);
                if ($data !== false && $data !== '') {
                    return $data;
                }
            }
        }

        return false;
    }

    protected function hexToColor(string $hex): int
    {
        $hex = ltrim($hex, '#');

        // Validate hex color format
        if (! preg_match('/^[0-9A-Fa-f]{6}$/', $hex)) {
            // Return black as fallback for invalid colors
            return $this->c['black'];
        }

        $r = hexdec(substr($hex, 0, 2));
        $g = hexdec(substr($hex, 2, 2));
        $b = hexdec(substr($hex, 4, 2));

        $color = imagecolorallocate($this->im, $r, $g, $b);

        // If color allocation fails, return black as fallback
        if ($color === false) {
            return $this->c['black'];
        }

        return $color;
    }

    protected function validateHexColor(string $color): string
    {
        $color = trim($color);

        // If it's already a valid hex color, return it
        if (preg_match('/^#[0-9A-Fa-f]{6}$/', $color)) {
            return $color;
        }

        // If it's a valid hex color without #, add it
        if (preg_match('/^[0-9A-Fa-f]{6}$/', $color)) {
            return '#'.$color;
        }

        // Return a default color if invalid
        return '#f0f0f0';
    }

    protected function getCornerRadius(): int
    {
        return self::CORNER_RADIUS;
    }

    protected function getQRCodeSize(): int
    {
        return self::QR_CODE_SIZE;
    }

    protected function getQRCodePadding(): int
    {
        return self::QR_CODE_PADDING;
    }

    protected function getQRCodeMargin(): int
    {
        return self::QR_CODE_MARGIN;
    }

    /**
     * Draw a numbered badge in a flyer corner.
     * Top-right for LTR, top-left for RTL (opposite of the QR code in bottom-left).
     */
    protected function addNumberBadge(int $flyerX, int $flyerY, int $number, ?int $flyerWidth = null): void
    {
        $flyerWidth = $flyerWidth ?? 400;
        $diameter = (int) max(28, min(48, $flyerWidth * 0.12));
        $inset = 12;
        $radius = (int) ($diameter / 2);

        $cx = $this->rtl
            ? $flyerX + $inset + $radius
            : $flyerX + $flyerWidth - $inset - $radius;
        $cy = $flyerY + $inset + $radius;

        $accentColor = $this->c['accent'];
        $whiteColor = $this->c['white'];

        $shadowColor = imagecolorallocatealpha($this->im, 0, 0, 0, 90);
        imagefilledellipse($this->im, $cx + 2, $cy + 2, $diameter, $diameter, $shadowColor);
        imagefilledellipse($this->im, $cx, $cy, $diameter, $diameter, $accentColor);

        $text = (string) $number;
        $fontSize = (int) max(11, min(20, $diameter * 0.45));
        $fontPath = $this->getSmartFontPath($text, 'bold');

        if (function_exists('imagettfbbox') && file_exists($fontPath)
            && ($bbox = imagettfbbox($fontSize, 0, $fontPath, $text)) !== false) {
            // addText() treats $y as the TOP of the text-box and internally adds
            // $textHeight to reach the baseline (see addTextWithTTF). Mirror that
            // height formula so the badge stays centered on (cx, cy).
            $textWidth = $bbox[4] - $bbox[0];
            $textHeight = $bbox[1] - $bbox[7];
            $textX = (int) ($cx - $textWidth / 2 - $bbox[0]);
            $textY = (int) ($cy - $textHeight / 2);
        } else {
            $textWidth = $this->getTextWidth($text, $fontSize, $fontPath);
            $textX = (int) ($cx - $textWidth / 2);
            $textY = (int) ($cy - $fontSize / 2);
        }

        $this->addText($text, $textX, $textY, $fontSize, $whiteColor, 'bold');
    }

    /**
     * Check if text contains RTL characters
     */
    protected function containsRTLCharacters(string $text): bool
    {
        return VisualText::readsFromTheRight($text);
    }

    /**
     * Get font path for a specific language
     */
    protected function getFontPathForLanguage(string $lang, string $weight): string
    {
        if (isset($this->fonts[$lang][$weight])) {
            return $this->fonts[$lang][$weight];
        }

        // Fallback to regular weight
        if (isset($this->fonts[$lang]['regular'])) {
            return $this->fonts[$lang]['regular'];
        }

        // Fallback to English fonts
        if (isset($this->fonts['en'][$weight])) {
            return $this->fonts['en'][$weight];
        }

        // Final fallback
        return $this->fonts['en']['regular'];
    }

    /**
     * Get the overlay text for an event, parsing variables if a template is provided
     */
    protected function getOverlayText(Event $event): string
    {
        $template = $this->getOption('overlay_text');

        // If no custom template, use default date format
        if (empty($template)) {
            return $this->formatEventDate($event);
        }

        return $this->parseOverlayText($template, $event);
    }

    /**
     * Parse overlay text template with event variables
     */
    protected function parseOverlayText(string $template, Event $event): string
    {
        try {
            Carbon::setLocale($this->contentLocale());
            // Render in the schedule's timezone (matching the text graphic path), not the
            // viewing user's / creator's timezone, so the image and text agree.
            $tz = $this->role->timezone ?? 'UTC';
            $startDate = $event->getStartDateTime(null, true, $tz);
            $endDate = $event->duration > 0 ? $event->getEndDateTime(null, true, $tz) : null;

            // Determine time format based on role's 24h setting
            $timeFormat = $this->role->use_24_hour_time ? 'H:i' : 'g:i A';

            // Append a 2-digit year to the compact date tokens only when the event
            // falls in a different year than "now" (schedule timezone), so a
            // next-year event isn't mistaken for the current year. Matches the
            // text-graphic path in EventTextGenerator::buildReplacements().
            $showYear = $startDate->year !== Carbon::now($tz)->year;
            $dmyFormat = $showYear ? 'j/n/y' : 'j/n';
            $mdyFormat = $showYear ? 'n/j/y' : 'n/j';

            $replacements = [
                // Date variables
                '{date_mdy}' => $startDate->format($mdyFormat),
                '{date_dmy}' => $startDate->format($dmyFormat),
                '{date_full_mdy}' => $startDate->format('m/d/Y'),
                '{date_full_dmy}' => $startDate->format('d/m/Y'),
                '{day_name}' => $startDate->translatedFormat('l'),
                '{day_short}' => $startDate->translatedFormat('D'),
                '{month}' => $startDate->format('n'),
                '{month_pad}' => $startDate->format('m'),
                '{month_name}' => $startDate->translatedFormat('F'),
                '{month_short}' => $startDate->translatedFormat('M'),
                '{day}' => $startDate->format('j'),
                '{day_pad}' => $startDate->format('d'),
                '{year}' => $startDate->format('Y'),
                '{time}' => $startDate->format($timeFormat),
                '{end_time}' => $endDate ? $endDate->format($timeFormat) : '',
                '{duration}' => $event->duration ?? '',

                // Event variables, in the graphic's language (as EventTextGenerator::buildReplacements())
                '{event_name}' => $event->nameInLanguage($this->contentLocale(), $this->role),
                '{short_description}' => $event->shortDescriptionInLanguage($this->contentLocale(), $this->role) ?? '',
                '{description}' => strip_tags($event->descriptionHtmlInLanguage($this->contentLocale(), $this->role) ?? ''),

                // Venue variables
                '{venue}' => $event->venue?->hasOwnName() ? ($event->venue->textInLanguage('name', $this->contentLocale()) ?? '') : '',
                '{city}' => $event->venue ? ($event->venue->textInLanguage('city', $this->contentLocale()) ?? '') : '',
                '{address}' => $event->venue ? ($event->venue->textInLanguage('address1', $this->contentLocale()) ?? '') : '',
                '{state}' => $event->venue ? ($event->venue->textInLanguage('state', $this->contentLocale()) ?? '') : '',
                '{country}' => $event->venue ? strtoupper((string) $event->venue->country_code) : '',

                // Ticket variables
                '{currency}' => $event->ticket_currency_code ?? '',
                '{price}' => EventTextGenerator::getPrice($event),
                '{coupon_code}' => $event->coupon_code ?? '',
                '{coupon_discount}' => $event->formatted_coupon_discount,
                '{discounted_price}' => $event->discounted_price,
                '{original_price}' => $event->original_price,
            ];

            // The caption's own custom fields: this schedule's answers, and never a private one.
            for ($i = 1; $i <= 10; $i++) {
                $replacements['{custom_'.$i.'}'] = '';
            }
            foreach (EventTextGenerator::customFieldTokens($event, $this->role, $this->forceEnglish) as $index => $value) {
                $replacements['{custom_'.$index.'}'] = $value;
            }

            $result = str_replace(array_keys($replacements), array_values($replacements), $template);

            // Clean up orphaned | separators when venue or city (or other fields) are blank
            $lines = explode("\n", $result);
            $lines = array_map(function ($line) {
                $line = preg_replace('/\s*\|\s*\|\s*/', ' | ', $line); // collapse "| |" into single "|"
                $line = preg_replace('/^\s*\|\s*/', '', $line);        // trim leading "|"
                $line = preg_replace('/\s*\|\s*$/', '', $line);        // trim trailing "|"

                return $line;
            }, $lines);

            return implode("\n", $lines);
        } catch (\Exception $e) {
            return $template;
        }
    }

    /**
     * Format event date for display with localized month names
     */
    protected function formatEventDate(Event $event): string
    {
        try {
            Carbon::setLocale($this->contentLocale());
            // Render in the schedule's timezone (matching the text graphic path).
            $tz = $this->role->timezone ?? 'UTC';
            $startDate = $event->getStartDateTime(null, true, $tz);

            if ($event->duration > 0 && $event->duration >= 24) {
                $endDate = $event->getEndDateTime(null, true, $tz);

                if (! $startDate->isSameDay($endDate)) {
                    // Multi-day event
                    if ($startDate->year !== $endDate->year) {
                        return $startDate->translatedFormat('M j, Y').' - '.$endDate->translatedFormat('M j, Y');
                    }

                    return $startDate->translatedFormat('M j').' - '.$endDate->translatedFormat('M j, Y');
                }
            }

            // Single date event
            return $startDate->translatedFormat('M j, Y');
        } catch (\Exception $e) {
            return 'Date TBD';
        }
    }
}
