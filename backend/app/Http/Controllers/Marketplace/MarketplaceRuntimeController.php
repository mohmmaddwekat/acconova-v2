<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Models\MarketplaceInstallation;
use App\Models\MarketplaceRelease;
use App\Services\Marketplace\MarketplaceGatewayService;
use App\Services\Marketplace\MarketplacePreviewService;
use App\Services\Marketplace\MarketplaceRuntimeService;
use App\Services\Workspace\WorkspaceFeaturePermissions;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

final class MarketplaceRuntimeController extends Controller
{
    public function __construct(
        private readonly MarketplaceRuntimeService $runtime,
        private readonly MarketplaceGatewayService $gateway,
        private readonly MarketplacePreviewService $previews,
    ) {}

    public function page(MarketplaceInstallation $installation): InertiaResponse
    {
        return Inertia::render('Marketplace/Run', ['installationId' => $installation->id]);
    }

    /** Hands the host page a short-lived URL for the tool's sandboxed document. */
    public function launch(Request $request, MarketplaceInstallation $installation): JsonResponse
    {
        WorkspaceFeaturePermissions::authorize($request->user(), 'workspace.settings.view');
        $this->own($installation);

        abort_unless($installation->enabled && $installation->isUsable(), 403);

        return response()->json(['url' => url('/marketplace-runtime/'.$this->runtime->issueToken($installation)).'/', 'help' => $installation->tool->liveRelease?->manifest['help'] ?? null, 'name' => $installation->tool->name_en]);
    }

    public function gateway(Request $request, MarketplaceInstallation $installation): JsonResponse
    {
        WorkspaceFeaturePermissions::authorize($request->user(), 'workspace.settings.view');
        $this->own($installation);

        $data = $request->validate(['capability' => ['required', 'string', 'max:60'], 'params' => ['nullable', 'array']]);
        $release = $this->runtime->releaseFor($installation);
        abort_if($release === null, 403);

        return response()->json(['data' => $this->gateway->call(
            app(TenantContext::class)->organization(),
            $request->user(),
            $installation,
            $release,
            $data['capability'],
            $data['params'] ?? [],
        )]);
    }

    /** Public, cookie-less asset route: the token is the credential. */
    public function asset(string $token, string $path = ''): Response
    {
        $resolved = $this->runtime->resolve($token);
        abort_if($resolved === null, 404);

        return $this->serve($resolved['release'], $path, '/marketplace-runtime/'.$token.'/');
    }

    /** Same sandboxed document, opened by an admin from a preview token. */
    public function previewAsset(string $token, string $path = ''): Response
    {
        $release = $this->previews->resolve($token);
        abort_if($release === null, 404);

        return $this->serve($release, $path, '/marketplace-preview/'.$token.'/');
    }

    /** Platform script every tool gets for free: the site language, and the frame height when shown inside a page. */
    private const SHIM = "(function(){var p=new URLSearchParams(location.search),l=p.get('lang');if(l){try{Object.defineProperty(navigator,'language',{get:function(){return l}});document.documentElement.lang=l;document.documentElement.dir=l==='ar'?'rtl':'ltr'}catch(e){}}if(p.get('slot')!==null){var st=document.createElement('style');st.textContent='html,body{background:transparent!important;padding:0!important;margin:0!important}';document.head.appendChild(st);var r=function(){parent.postMessage({type:'acconova:resize',height:Math.ceil(document.documentElement.getBoundingClientRect().height)},'*')};addEventListener('load',function(){new ResizeObserver(r).observe(document.documentElement);r()})}})();";

    private function serve(MarketplaceRelease $release, string $path, string $base): Response
    {
        $entry = (string) ($release->manifest['entrypoint'] ?? '');
        $headers = [
            'Content-Security-Policy' => "sandbox allow-scripts; default-src 'none'; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; font-src 'self' data:; connect-src 'none'; frame-ancestors 'self'",
            'Access-Control-Allow-Origin' => '*',
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'no-referrer',
            'X-Robots-Tag' => 'noindex, nofollow',
            'Cache-Control' => 'private, no-store',
        ];

        if ($path === '__acconova.js') {
            return response(self::SHIM, 200, $headers + ['Content-Type' => 'application/javascript; charset=utf-8']);
        }

        if ($path === '') {
            $html = '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><base href="'.e($base).'"></head><body><div id="root"></div>'
                .'<script src="__acconova.js"></script><script type="module" src="'.e($entry).'"></script></body></html>';

            return response($html, 200, $headers + ['Content-Type' => 'text/html; charset=utf-8']);
        }

        $asset = $this->runtime->asset($release, $path);
        abort_if($asset === null, 404);

        return response($asset['body'], 200, $headers + ['Content-Type' => $asset['mime']]);
    }

    private function own(MarketplaceInstallation $installation): void
    {
        abort_unless($installation->organization_id === app(TenantContext::class)->organization()->id, 404);
    }
}
