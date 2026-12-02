<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\AuditLog;
use App\Models\DiningTable;
use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\Output\QROutputInterface;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use Illuminate\Support\Str;

/**
 * Builds the customer ordering URL embedded in a table QR code and renders
 * that URL as a self-contained SVG image.
 *
 * QR codes are regenerated whenever a token is rotated so printed cards that
 * leak outside the restaurant stop working immediately.
 */
class TableQrService
{
    public function targetUrl(DiningTable $table): string
    {
        $baseUrl = trim((string) config('restaurant.tailscale_url'));

        if ($baseUrl === '') {
            $request = request();

            // Artisan has a synthetic request; use APP_URL outside HTTP.
            $baseUrl = app()->runningInConsole() && $request->route() === null
                ? config('app.url')
                : $request->getSchemeAndHttpHost();
        }

        return rtrim($baseUrl, '/').'/order/table/'.rawurlencode((string) $table->qr_token);
    }

    public function generateSvg(DiningTable $table): string
    {
        $options = new QROptions([
            'version' => QRCode::VERSION_AUTO,
            'outputType' => QROutputInterface::MARKUP_SVG,
            'eccLevel' => EccLevel::M,
            'outputBase64' => false,
            'addQuietzone' => true,
            'svgAddXmlHeader' => false,
        ]);

        return (new QRCode($options))->render($this->targetUrl($table));
    }

    public function regenerateToken(DiningTable $table, ?int $actorId = null): DiningTable
    {
        $oldToken = (string) $table->qr_token;

        do {
            $newToken = Str::random(32);
        } while (DiningTable::withTrashed()->where('qr_token', $newToken)->exists());

        $table->forceFill(['qr_token' => $newToken])->save();

        AuditLog::record(
            'dining_table.qr_regenerated',
            $table,
            ['qr_token' => substr($oldToken, 0, 6).'***'],
            ['qr_token' => substr($newToken, 0, 6).'***'],
            $actorId,
        );

        return $table->refresh();
    }
}
