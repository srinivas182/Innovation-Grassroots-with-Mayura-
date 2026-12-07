<?php

namespace App\Modules\Ventures\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Platform\Actions\RecordAuditEvent;
use App\Modules\Ventures\Documents\DocumentStorage;
use App\Modules\Ventures\Models\Document;
use App\Modules\Ventures\Models\Venture;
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
        ], [
            'file.max' => 'Files can be up to 20 MB.',
            'file.mimes' => 'Upload a PDF, Word, Excel, PowerPoint, PNG or JPG file.',
        ]);

        /** @var User $user */
        $user = $request->user();
        /** @var UploadedFile $file */
        $file = $request->file('file');
        $this->storage->store($file, $venture, $user, $venture->folders()->findOrFail($data['folder_id']));

        return back()->with('status', 'document-uploaded');
    }

    public function download(Request $request, Document $document): StreamedResponse
    {
        Gate::authorize('download', $document);

        /** @var User $user */
        $user = $request->user();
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
