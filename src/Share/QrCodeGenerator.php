<?php

namespace App\Share;

use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\Writer\PngWriter;
use Endroid\QrCode\Writer\SvgWriter;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\EventListener\AbstractSessionListener;

/**
 * QR codes to print on flyers and stand signs (#78), pointing to a public page.
 * The association's logo sits in the middle of the PNG when it has one; the code
 * then uses the highest error correction so it still reads.
 */
final class QrCodeGenerator
{
    public const array FORMATS = ['png' => 'image/png', 'svg' => 'image/svg+xml'];

    public function __construct(
        #[Autowire(param: 'app.upload_dir')]
        private readonly string $uploadDir,
    ) {
    }

    /** @param ?string $logo path of the logo under the upload directory, e.g. organisation/logo/x.png */
    public function generate(string $url, string $format, ?string $logo = null): string
    {
        if (!isset(self::FORMATS[$format])) {
            throw new \InvalidArgumentException(sprintf('Unknown QR code format "%s".', $format));
        }
        $logoPath = $logo !== null && $format === 'png' ? $this->rasterLogo($logo) : null;

        return (new Builder(
            writer: $format === 'svg' ? new SvgWriter() : new PngWriter(),
            data: $url,
            errorCorrectionLevel: $logoPath !== null ? ErrorCorrectionLevel::High : ErrorCorrectionLevel::Medium,
            size: 600,
            margin: 24,
            logoPath: $logoPath ?? '',
            logoResizeToWidth: $logoPath !== null ? 140 : null,
            logoPunchoutBackground: $logoPath !== null,
        ))->build()->getString();
    }

    /** The image as a download, cached a day by browsers and proxies (the page's address rarely changes). */
    public function response(string $url, string $format, string $filename, ?string $logo = null): Response
    {
        $response = new Response($this->generate($url, $format, $logo), 200, [
            'Content-Type' => self::FORMATS[$format],
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_INLINE, $filename . '.' . $format),
        ]);
        $response->setPublic();
        $response->setMaxAge(86400);
        // Same image for everyone: the session must not turn it private.
        $response->headers->set(AbstractSessionListener::NO_AUTO_CACHE_CONTROL_HEADER, 'true');

        return $response;
    }

    /** Only a PNG or JPEG logo can be drawn on the code (GD); anything else is left out. */
    private function rasterLogo(string $logo): ?string
    {
        $path = rtrim($this->uploadDir, '/') . '/' . ltrim($logo, '/');
        if (!is_file($path) || !in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), ['png', 'jpg', 'jpeg'], true)) {
            return null;
        }

        return $path;
    }
}
