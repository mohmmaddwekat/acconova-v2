<?php

namespace App\Http\Controllers\Procurement;

use App\Http\Controllers\Controller;
use App\Services\Workspace\WorkspaceFeaturePermissions;
use App\Tenancy\TenantContext;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

final class TenderDocumentController extends Controller
{
    public function index(Request $request, int $tender): JsonResponse
    {
        $this->authorizeDocument($request);
        $org = app(TenantContext::class)->id();
        $this->findTender($org, $tender);

        return response()->json(['data' => self::documents($org, $tender)->orderByDesc('id')->get([
            'id', 'name', 'visibility', 'size', 'sha256', 'uploaded_by', 'created_at', 'archived_at', 'archived_by', 'archive_reason',
        ])])->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request, int $tender): JsonResponse
    {
        $this->authorizeDocument($request, true);
        $org = app(TenantContext::class)->id();
        $this->findTender($org, $tender);
        $input = $request->validate(['file' => ['required', 'file', 'mimetypes:application/pdf', 'max:5120'], 'visibility' => ['required', 'in:internal,suppliers']]);
        $file = $request->file('file');
        $source = $file->getRealPath();
        if (! $source || file_get_contents($source, false, null, 0, 5) !== '%PDF-' || strtolower($file->getClientOriginalExtension()) !== 'pdf') {
            throw ValidationException::withMessages(['file' => 'Only PDF documents are supported.']);
        }
        $name = Str::limit(preg_replace('/[\p{C}]/u', '', $file->getClientOriginalName()) ?: 'document.pdf', 170, '');
        $hash = hash_file('sha256', $source);
        $size = $file->getSize();
        abort_unless($hash && $size > 0, 422);
        $directory = 'procurement/tenders/'.$org.'/'.$tender;
        $filename = Str::uuid()->toString().'.pdf';
        $path = $directory.'/'.$filename;
        $disk = Storage::disk('local');
        $written = false;
        try {
            $id = DB::transaction(function () use ($request, $org, $tender, $input, $file, $name, $hash, $size, $directory, $filename, $path, $disk, &$written): int {
                DB::table('organizations')->where('id', $org)->lockForUpdate()->first();
                $row = $this->findTender($org, $tender, true);
                abort_unless($row->status === 'draft', 422, 'Documents are immutable after publication.');
                abort_if(self::documents($org, $tender)->count() >= 20, 422, 'The tender has reached its document limit, including archived versions.');
                abort_if(DB::table('procurement_tender_documents')->where('organization_id', $org)->sum('size') + $size > 524288000, 422, 'Tender document storage limit reached.');
                $written = true;
                abort_unless($disk->putFileAs($directory, $file, $filename, 'private') === $path, 503);
                $id = self::documents($org, $tender)->insertGetId([
                    'organization_id' => $org, 'tender_id' => $tender, 'visibility' => $input['visibility'], 'name' => $name,
                    'storage_path' => $path, 'size' => $size, 'sha256' => $hash, 'uploaded_by' => $request->user()->id,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                $this->invalidate($org, $tender);

                return (int) $id;
            });
        } catch (Throwable $error) {
            if ($written) {
                $disk->delete($path);
            }
            throw $error;
        }

        return response()->json(['data' => ['id' => $id]], 201);
    }

    public function archive(Request $request, int $tender, int $document): JsonResponse
    {
        $this->authorizeDocument($request, true);
        $org = app(TenantContext::class)->id();
        $input = $request->validate(['reason' => ['required', 'string', 'max:2000']]);
        DB::transaction(function () use ($request, $org, $tender, $document, $input): void {
            DB::table('organizations')->where('id', $org)->lockForUpdate()->first();
            $row = $this->findTender($org, $tender, true);
            abort_unless($row->status === 'draft', 422);
            $record = self::documents($org, $tender)->where('id', $document)->lockForUpdate()->first();
            abort_unless($record, 404);
            abort_if($record->archived_at !== null, 422);
            self::documents($org, $tender)->where('id', $document)->update([
                'archived_at' => now(), 'archived_by' => $request->user()->id, 'archive_reason' => $input['reason'], 'updated_at' => now(),
            ]);
            $this->invalidate($org, $tender);
        });

        return response()->json(['data' => ['id' => $document]]);
    }

    public function download(Request $request, int $tender, int $document): BinaryFileResponse
    {
        $this->authorizeDocument($request);
        $org = app(TenantContext::class)->id();
        $this->findTender($org, $tender);

        return self::file(self::documents($org, $tender)->where('id', $document)->first());
    }

    public static function shared(int $organization, int $tender): Builder
    {
        return self::documents($organization, $tender)->where('visibility', 'suppliers')->whereNull('archived_at');
    }

    public static function file(?object $record): BinaryFileResponse
    {
        abort_unless($record, 404);
        $disk = Storage::disk('local');
        abort_unless($disk->exists($record->storage_path), 404);
        $path = $disk->path($record->storage_path);
        abort_unless(hash_file('sha256', $path) === $record->sha256, 409, 'Document integrity check failed.');
        $response = response()->download($path, 'tender-document-'.$record->id.'.pdf', [
            'Content-Type' => 'application/pdf', 'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff', 'Content-Security-Policy' => "default-src 'none'; sandbox",
            'Referrer-Policy' => 'no-referrer',
        ]);
        $response->setPrivate();
        $response->headers->set('Cache-Control', 'private, no-store, max-age=0');

        return $response;
    }

    private static function documents(int $organization, int $tender): Builder
    {
        return DB::table('procurement_tender_documents')->where('organization_id', $organization)->where('tender_id', $tender);
    }

    private function findTender(int $organization, int $tender, bool $lock = false): object
    {
        $query = DB::table('procurement_tenders')->where('organization_id', $organization)->where('id', $tender);
        $row = ($lock ? $query->lockForUpdate() : $query)->first();
        abort_unless($row, 404);

        return $row;
    }

    private function invalidate(int $organization, int $tender): void
    {
        DB::table('procurement_tender_approvals')->where('organization_id', $organization)->where('tender_id', $tender)
            ->where('status', 'pending')->update(['status' => 'superseded', 'updated_at' => now()]);
    }

    private function authorizeDocument(Request $request, bool $manage = false): void
    {
        WorkspaceFeaturePermissions::authorize($request->user(), 'finance.tenders.view');
        if ($manage) {
            WorkspaceFeaturePermissions::authorize($request->user(), 'finance.tenders.manage');
        }
    }
}
