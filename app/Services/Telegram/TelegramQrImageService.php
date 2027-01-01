<?php

namespace App\Services\Telegram;

use App\Support\Formatters;
use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use RuntimeException;

/**
 * Server-side QRIS PNG Image Renderer for Telegram sendPhoto.
 * Generates sharp >= 520x520px PNGs with generous white quiet zone (margin)
 * using chillerlan/php-qrcode. Uses GD with crisp header/footer banner when available
 * (Docker production) and falls back to a pure-PHP zlib PNG encoder when GD is absent.
 */
class TelegramQrImageService
{
    public function renderPng(
        string $qrisPayload,
        ?string $orderCode = null,
        ?int $amountIdr = null,
        string $title = 'TRINET QRIS'
    ): string {
        $payload = trim($qrisPayload);
        if ($payload === '') {
            throw new RuntimeException('QRIS payload kosong, tidak dapat membuat gambar QR.');
        }

        $options = new QROptions([
            'eccLevel' => EccLevel::M,
            'addQuietzone' => true,
            'quietzoneSize' => 4,
        ]);

        $matrix = (new QRCode($options))->getQRMatrix($payload);
        $matrixSize = $matrix->getSize();

        // Scale modules cleanly so QR image is at least 520x520px
        $scale = max(6, (int) ceil(520 / max(1, $matrixSize)));
        $qrPx = $matrixSize * $scale;

        if (extension_loaded('gd') && function_exists('imagecreatetruecolor')) {
            return $this->renderWithGd($matrix, $matrixSize, $scale, $qrPx, $title, $orderCode, $amountIdr);
        }

        return $this->renderPurePhpPng($matrix, $matrixSize, $scale, $qrPx);
    }

    protected function renderWithGd(
        object $matrix,
        int $matrixSize,
        int $scale,
        int $qrPx,
        string $title,
        ?string $orderCode,
        ?int $amountIdr
    ): string {
        $hasBanner = $orderCode !== null || $amountIdr !== null;
        $headerH = $hasBanner ? 64 : 20;
        $footerH = $hasBanner ? 58 : 20;
        $padX = 24;

        $width = $qrPx + ($padX * 2);
        $height = $qrPx + $headerH + $footerH;

        $img = imagecreatetruecolor($width, $height);
        $white = imagecolorallocate($img, 255, 255, 255);
        $navy = imagecolorallocate($img, 15, 23, 42);
        $sky = imagecolorallocate($img, 2, 132, 199);
        $muted = imagecolorallocate($img, 100, 116, 139);
        $border = imagecolorallocate($img, 226, 232, 240);

        imagefilledrectangle($img, 0, 0, $width, $height, $white);
        // Subtle top accent line
        imagefilledrectangle($img, 0, 0, $width, 6, $sky);

        if ($hasBanner) {
            $headerText = strtoupper($title);
            $font = 5;
            $tw = imagefontwidth($font) * strlen($headerText);
            imagestring($img, $font, max(10, (int) (($width - $tw) / 2)), 20, $headerText, $navy);

            if ($amountIdr !== null) {
                $amtText = Formatters::rupiah($amountIdr);
                $aw = imagefontwidth(5) * strlen($amtText);
                imagestring($img, 5, max(10, (int) (($width - $aw) / 2)), 42, $amtText, $sky);
            }
        }

        // Draw QR modules
        for ($y = 0; $y < $matrixSize; $y++) {
            for ($x = 0; $x < $matrixSize; $x++) {
                if ($matrix->check($x, $y)) {
                    $px = $padX + ($x * $scale);
                    $py = $headerH + ($y * $scale);
                    imagefilledrectangle($img, $px, $py, $px + $scale - 1, $py + $scale - 1, $navy);
                }
            }
        }

        if ($hasBanner) {
            imageline($img, $padX, $headerH + $qrPx + 8, $width - $padX, $headerH + $qrPx + 8, $border);
            $foot = trim(($orderCode ? "Ref: {$orderCode}" : '').'  |  trinet.web.id');
            $fw = imagefontwidth(3) * strlen($foot);
            imagestring($img, 3, max(10, (int) (($width - $fw) / 2)), $headerH + $qrPx + 22, $foot, $muted);
        }

        ob_start();
        imagepng($img, null, 6);
        $png = (string) ob_get_clean();
        imagedestroy($img);

        return $png;
    }

    /**
     * Pure-PHP RFC-2083 8-bit grayscale PNG encoder using zlib (works even without ext-gd).
     */
    protected function renderPurePhpPng(object $matrix, int $matrixSize, int $scale, int $qrPx): string
    {
        $raw = '';
        for ($y = 0; $y < $matrixSize; $y++) {
            $rowBytes = '';
            for ($x = 0; $x < $matrixSize; $x++) {
                $pixel = $matrix->check($x, $y) ? "\x0F" : "\xFF"; // dark slate vs pure white
                $rowBytes .= str_repeat($pixel, $scale);
            }
            $scanline = "\x00".$rowBytes; // PNG filter type 0 (None)
            $raw .= str_repeat($scanline, $scale);
        }

        $ihdr = pack('NNCCCCC', $qrPx, $qrPx, 8, 0, 0, 0, 0); // 8-bit grayscale
        $idat = gzcompress($raw, 6);

        return "\x89PNG\r\n\x1a\n"
            .$this->pngChunk('IHDR', $ihdr)
            .$this->pngChunk('IDAT', (string) $idat)
            .$this->pngChunk('IEND', '');
    }

    protected function pngChunk(string $type, string $data): string
    {
        return pack('N', strlen($data)).$type.$data.pack('N', crc32($type.$data));
    }
}
