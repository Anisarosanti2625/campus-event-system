<?php

declare(strict_types=1);

namespace App\Core;

use chillerlan\QRCode\QRCode as QrRenderer;
use chillerlan\QRCode\QROptions;

/**
 * Local QR Code generation.
 *
 * The QR payload (for example a ticket check-in code) never leaves the server:
 * the SVG is generated in-process and streamed back to the authenticated user.
 */
final class QrCode
{
    public static function svg(string $data, int $scale = 6): string
    {
        $options = new QROptions([
            'outputType' => QrRenderer::OUTPUT_MARKUP_SVG,
            'outputBase64' => false,
            'eccLevel' => QrRenderer::ECC_M,
            'scale' => max(1, $scale),
            'addQuietzone' => true,
            'svgUseFillAttributes' => true,
        ]);

        return (new QrRenderer($options))->render($data);
    }
}
