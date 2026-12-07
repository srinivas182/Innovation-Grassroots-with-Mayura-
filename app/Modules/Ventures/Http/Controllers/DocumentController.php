<?php

namespace App\Modules\Ventures\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Platform\Actions\RecordAuditEvent;
use App\Modules\Ventures\Documents\DocumentStorage;
use App\Modules\Ventures\Documents\Watermarked;
use App\Modules\Ventures\Models\Document;
use App\Modules\Ventures\Models\DocumentView;
use App\Modules\Ventures\Models\NdaAcceptance;
use App\Modules\Ventures\Models\Venture;
use App\Modules\Ventures\Support\DataRoomChecklist;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DocumentController extends Controller
{
    public function __construct(private readonly DocumentStorage $storage) {}

    public function store(Request $request, Venture $venture): RedirectResponse
    {
        Gate::authorize('update', $venture);

        $data = $request->validate([
            'file' => DocumentStorage::rules(),
            'folder_id' => ['required', 'integer', Rule::exists('data_room_folders', 'id')->where('venture_id', $venture->id)],
            'checklist_item' => ['nullable', Rule::in(array_keys(DataRoomChecklist::items()))],
        ], [
            'file.max' => 'Files can be up to 20 MB.',
            'file.mimes' => 'Upload a PDF, Word, Excel, PowerPoint, PNG or JPG file.',
        ]);

        /** @var User $user */
        $user = $request->user();
        /** @var UploadedFile $file */
        $file = $request->file('file');
        $document = $this->storage->store($file, $venture, $user, $venture->folders()->findOrFail($data['folder_id']));
        if (! empty($data['checklist_item'])) {
            $document->update(['checklist_item' => $data['checklist_item']]);
        }

        return back()->with('status', 'document-uploaded');
    }

    public function download(Request $request, Document $document): StreamedResponse|RedirectResponse
    {
        Gate::authorize('download', $document);

        /** @var User $user */
        $user = $request->user();
        $owner = $document->documentable;

        if ($owner instanceof Venture && ! $owner->isFounder($user)) {
            // Data room NDA: anyone other than the founders accepts it before downloading.
            if ($owner->nda_required && ! NdaAcceptance::where('venture_id', $owner->id)->where('user_id', $user->id)->where('nda_hash', $owner->ndaHash())->exists()) {
                return to_route('ventures.nda.show', $owner);
            }

            // Every investor download is stamped (or renamed) for them and logged.
            app(RecordAuditEvent::class)->handle('document.downloaded', $document);

            return $this->storage->download($document, $user, mark: true, onMarked: fn (Watermarked $w) => DocumentView::create([
                'document_id' => $document->id, 'user_id' => $user->id, 'ip_address' => $request->ip(), 'viewed_at' => now(),
                'file_name' => $w->fileName, 'watermarked' => $w->marked,
            ]));
        }

        app(RecordAuditEvent::class)->handle('document.downloaded', $document);

        return $this->storage->download($document, $user);
    }

    public function destroy(Document $document): RedirectResponse
    {
        Gate::authorize('delete', $document);
        $this->storage->delete($document);

        return back();
    }
}
