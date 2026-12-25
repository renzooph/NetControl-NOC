<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Monitoring\PrometheusMetricsService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class PrometheusController extends Controller
{
    public function __invoke(Request $request, PrometheusMetricsService $prometheus): Response
    {
        if (! config('netcontrol.prometheus.enabled', true)) {
            abort(404);
        }

        $expectedToken = (string) config('netcontrol.prometheus.bearer_token', '');
        if ($expectedToken !== '') {
            $provided = (string) $request->bearerToken();
            if (! hash_equals($expectedToken, $provided)) {
                abort(401, 'Invalid Prometheus scrape token.');
            }
        }

        return response($prometheus->render(), 200, [
            'Content-Type' => 'text/plain; version=0.0.4; charset=utf-8',
        ]);
    }
}
