<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use App\Support\ReleaseArchive;
use Illuminate\Support\Facades\Log;

/**
 * Runs migrations and cache clears after an FTP upload. Off unless
 * DEPLOY_SECRET is set on the server, and it needs the matching
 * X-Deploy-Token header. Any other request gets a plain 404.
 */
class DeployController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $secret = (string) config('app.deploy_secret');
        if ($secret === '' || ! hash_equals($secret, (string) $request->header('X-Deploy-Token'))) {
            abort(404);
        }

        $action = (string) $request->input('action', 'migrate');
        $commands = match ($action) {
            'migrate' => [['migrate', ['--force' => true]]],
            'clear-cache' => [['view:clear', []], ['route:clear', []], ['cache:clear', []]],
            // Unpack the single release.zip the workflow uploaded, then migrate and clear caches.
            'deploy' => [['migrate', ['--force' => true]], ['view:clear', []], ['route:clear', []], ['cache:clear', []]],
            default => abort(422, 'Unknown action.'),
        };

        $zipPath = base_path('release.zip');
        if ($action === 'deploy' && ! is_file($zipPath)) {
            abort(422, 'No release.zip to unpack.');
        }

        try {
            $output = [];
            if ($action === 'deploy') {
                set_time_limit(300);
                $output[] = 'Unpacked '.ReleaseArchive::extract($zipPath, base_path()).' files.';
                unlink($zipPath);
            }
            foreach ($commands as [$command, $options]) {
                Artisan::call($command, $options);
                $output[] = trim(Artisan::output());
            }

            return response()->json(['ok' => true, 'action' => $action, 'output' => $output]);
        } catch (\Throwable $e) {
            Log::error('Deploy action failed', ['action' => $action, 'error' => $e->getMessage()]);

            return response()->json(['ok' => false, 'action' => $action, 'error' => 'Command failed. See the application log.'], 500);
        }
    }
}
