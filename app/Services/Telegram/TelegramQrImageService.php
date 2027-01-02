<?php

namespace App\Services\Telegram;

use App\Models\TelegramLog;
use App\Support\Formatters;
use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\Common\Version;
use chillerlan\QRCode\Data\QRMatrix;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use InvalidArgumentException;
use Throwable;

/**
 * Server-side EMVCo QRIS PNG Image Renderer for Telegram sendPhoto.
 *
 * Key guarantees:
 * - Strictly validates EMVCo QRIS payload (non-empty, >= 60 chars, starts with "000201").
 * - Uses chillerlan/php-qrcode v6 properly via addByteSegment($payload) + getQRMatrix()
 *   with Version::AUTO and EccLevel::L (never silent empty Version 1 21x21 matrix!).
 * - Renders razor-sharp pure #000000 modules on pure #FFFFFF using nearest-neighbor
 *   imagecopyresized() with >= 4-module quiet zone and >= 640x640px QR area inside a
 *   ~760-800px wide canvas so Telegram JPEG compression never degrades scanability.
 */
class TelegramQrImageService
{
    public const MIN_QRIS_LENGTH = 60;

    public const MIN_QR_PIXEL_SIZE = 640;

    public function isValidQrisPayload(?string $qrisPayload): bool
    {
        $payload = trim((string) $qrisPayload);

        return $payload !== ''
            && strlen($payload) >= self::MIN_QRIS_LENGTH
            && str_starts_with($payload, '000201');
    }

    /**
     * Validate EMVCo QRIS payload strictly; logs an error to telegram_logs on failure.
     *
     * @throws InvalidArgumentException
     */
    public function validateQrisPayload(?string $qrisPayload, ?string $chatId = null, ?string $context = null): string
    {
        $payload = trim((string) $qrisPayload);

        if (! $this->isValidQrisPayload($payload)) {
            $reason = $payload === ''
                ? 'Payload QRIS kosong.'
                : 'Payload QRIS tidak valid (harus diawali "000201" dan minimal '.self::MIN_QRIS_LENGTH.' karakter; diterima '.strlen($payload).' karakter).';

            $this->logValidationError($chatId, $context ?? 'qris_render', $reason, strlen($payload));

            throw new InvalidArgumentException($reason);
        }

        return $payload;
    }

    /**
     * Build the QRMatrix for a validated EMVCo QRIS payload using Version::AUTO + addByteSegment().
     */
    public function buildMatrix(string $qrisPayload, ?string $chatId = null, ?string $context = null): QRMatrix
    {
        $payload = $this->validateQrisPayload($qrisPayload, $chatId, $context);

        $options = new QROptions([
            'version' => Version::AUTO,
            'eccLevel' => EccLevel::L,
            'addQuietzone' => true,
            'quietzoneSize' => 4,
        ]);

        // CRITICAL for chillerlan/php-qrcode v6: getQRMatrix() takes NO arguments;
        // the payload MUST be added via addByteSegment() first!
        $qrcode = new QRCode($options);
        $qrcode->addByteSegment($payload);

        return $qrcode->getQRMatrix();
    }

    public function renderPng(
        string $qrisPayload,
        ?string $orderCode = null,
        ?int $amountIdr = null,
        string $title = 'TRINET QRIS',
        ?string $chatId = null
    ): string {
        $matrix = $this->buildMatrix($qrisPayload, $chatId, $orderCode);
        $matrixSize = $matrix->getSize();

        // Integer module scale ensuring the QR area itself is at least 640x640px
        $scale = max(8, (int) ceil(self::MIN_QR_PIXEL_SIZE / max(1, $matrixSize)));
        $qrPx = $matrixSize * $scale;

        if (extension_loaded('gd') && function_exists('imagecreatetruecolor')) {
            return $this->renderWithGd($matrix, $matrixSize, $scale, $qrPx, $title, $orderCode, $amountIdr);
        }

        return $this->renderPurePhpPng($matrix, $matrixSize, $scale, $qrPx);
    }

    protected function renderWithGd(
        QRMatrix $matrix,
        int $matrixSize,
        int $scale,
        int $qrPx,
        string $title,
        ?string $orderCode,
        ?int $amountIdr
    ): string {
        $hasBanner = $orderCode !== null || $amountIdr !== null;
        $headerH = $hasBanner ? 86 : 24;
        $footerH = $hasBanner ? 64 : 24;
        $minPadX = 36;

        $width = max(760, $qrPx + ($minPadX * 2));
        $height = $headerH + $qrPx + $footerH;
        $qrOffsetX = (int) floor(($width - $qrPx) / 2);

        $img = imagecreatetruecolor($width, $height);
        $pureWhite = imagecolorallocate($img, 255, 255, 255);
        $pureBlack = imagecolorallocate($img, 0, 0, 0);
        $navy = imagecolorallocate($img, 15, 23, 42);
        $sky = imagecolorallocate($img, 2, 132, 199);
        $muted = imagecolorallocate($img, 100, 116, 139);
        $border = imagecolorallocate($img, 226, 232, 240);

        imagefilledrectangle($img, 0, 0, $width - 1, $height - 1, $pureWhite);
        // Subtle top brand accent bar (well clear of QR area)
        imagefilledrectangle($img, 0, 0, $width - 1, 8, $sky);

        if ($hasBanner) {
            $headerText = strtoupper($title);
            $font = 5;
            $tw = imagefontwidth($font) * strlen($headerText);
            imagestring($img, $font, max(12, (int) (($width - $tw) / 2)), 24, $headerText, $navy);

            if ($amountIdr !== null) {
                $amtText = Formatters::rupiah($amountIdr);
                $aw = imagefontwidth(5) * strlen($amtText);
                imagestring($img, 5, max(12, (int) (($width - $aw) / 2)), 50, $amtText, $sky);
            }
        }

        // Build 1:1 module bitmap in pure #000000 on pure #FFFFFF, then upscale with
        // strict nearest-neighbor imagecopyresized() so edges are razor-sharp (zero blur)
        $rawQr = imagecreatetruecolor($matrixSize, $matrixSize);
        $rawWhite = imagecolorallocate($rawQr, 255, 255, 255);
        $rawBlack = imagecolorallocate($rawQr, 0, 0, 0);
        imagefilledrectangle($rawQr, 0, 0, $matrixSize - 1, $matrixSize - 1, $rawWhite);

        for ($y = 0; $y < $matrixSize; $y++) {
            for ($x = 0; $x < $matrixSize; $x++) {
                if ($matrix->check($x, $y)) {
                    imagesetpixel($rawQr, $x, $y, $rawBlack);
                }
            }
        }

        imagecopyresized(
            $img,
            $rawQr,
            $qrOffsetX,
            $headerH,
            0,
            0,
            $qrPx,
            $qrPx,
            $matrixSize,
            $matrixSize
        );
        imagedestroy($rawQr);

        if ($hasBanner) {
            $lineY = $headerH + $qrPx + 14;
            imageline($img, $minPadX, $lineY, $width - $minPadX, $lineY, $border);
            $foot = trim(($orderCode ? "Ref: {$orderCode}" : '').'  |  trinet.web.id');
            $fw = imagefontwidth(4) * strlen($foot);
            imagestring($img, 4, max(12, (int) (($width - $fw) / 2)), $lineY + 14, $foot, $muted);
        }

        ob_start();
        imagepng($img, null, 6);
        $png = (string) ob_get_clean();
        imagedestroy($img);

        unset($pureBlack);

        return $png;
    }

    /**
     * Pure-PHP RFC-2083 8-bit grayscale PNG encoder using zlib (works even without ext-gd).
     * Uses pure black (#000000) on pure white (#FFFFFF) with exact integer scaling.
     */
    protected function renderPurePhpPng(QRMatrix $matrix, int $matrixSize, int $scale, int $qrPx): string
    {
        $raw = '';
        for ($y = 0; $y < $matrixSize; $y++) {
            $rowBytes = '';
            for ($x = 0; $x < $matrixSize; $x++) {
                $pixel = $matrix->check($x, $y) ? "\x00" : "\xFF"; // pure black vs pure white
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

    protected function logValidationError(?string $chatId, string $context, string $reason, int $length): void
    {
        try {
            TelegramLog::query()->create([
                'direction' => 'outbound',
                'telegram_chat_id' => $chatId ?: 'system',
                'event_type' => 'qris_invalid_payload',
                'command_or_action' => substr($context, 0, 120),
                'payload_summary' => ['payload_length' => $length],
                'status' => 'failed',
                'error_message' => $reason,
                'created_at' => now()->utc(),
            ]);
        } catch (Throwable) {
            // Safe ignore if logging fails
        }
    }
}
