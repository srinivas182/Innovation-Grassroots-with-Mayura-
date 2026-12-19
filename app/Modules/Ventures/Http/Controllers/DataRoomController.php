<?php

namespace App\Modules\Ventures\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Identity\Actions\SendOneTimeCode;
use App\Modules\Identity\Actions\VerifyOneTimeCode;
use App\Modules\Identity\Models\OneTimeCode;
use App\Modules\Identity\Support\MobileNumber;
use App\Modules\Platform\Actions\RecordAuditEvent;
use App\Modules\Platform\Legal\Models\LegalDocument;
use App\Modules\Ventures\Documents\DocumentStorage;
use App\Modules\Ventures\Models\DataRoomFolder;
use App\Modules\Ventures\Models\Document;
use App\Modules\Ventures\Models\DocumentView;
use App\Modules\Ventures\Models\NdaAcceptance;
use App\Modules\Ventures\Models\Venture;
use App\Modules\Ventures\Support\DataRoomChecklist;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** FO-06 Data room manager: folders, required-document checklist, NDA and who viewed what. */
class DataRoomController extends Controller
{
    public const DEFAULT_NDA = "By opening this data room you agree to keep all documents and information confidential, to use them only to evaluate a possible investment in or partnership with this venture, and not to share, copy or use them for any other purpose without the founders' written permission. This agreement lasts for two years from the date you accept it.";

    public function show(Venture $venture, DocumentStorage $storage): Response
    {
        Gate::authorize('update', $venture);
        $venture->ensureDefaultFolders();
        $venture->load(['folders', 'documents.views.user:id,name']);

        return Inertia::render('ventures/data-room', [
            'venture' => [
                'slug' => $venture->slug, 'name' => $venture->name, 'ndaRequired' => $venture->nda_required,
                'ndaText' => $venture->nda_text ?? self::DEFAULT_NDA,
            ],
            'folders' => $venture->folders->map(fn (DataRoomFolder $f): array => [
                'id' => $f->id, 'name' => $f->name, 'isDefault' => $f->is_default,
                'documents' => $venture->documents->where('folder_id', $f->id)->values()->map(fn (Document $d): array => [
                    'id' => $d->id, 'name' => $d->original_name, 'size' => $d->size, 'checklistItem' => $d->checklist_item,
                    'uploadedAt' => $d->created_at->toDateString(), 'url' => $storage->temporaryLink($d),
                    'views' => $d->views->sortByDesc('viewed_at')->values()->map(fn (DocumentView $v): array => [
                        'name' => $v->user->name, 'at' => $v->viewed_at->toDateTimeString(), 'ago' => $v->viewed_at->diffForHumans(),
                    ]),
                ]),
            ]),
            'checklist' => DataRoomChecklist::progress($venture),
            'recentViews' => $venture->documents->flatMap(fn (Document $d) => $d->views->map(fn (DocumentView $v): array => ['name' => $v->user->name, 'document' => $d->original_name,
                'at' => $v->viewed_at->toIso8601String(), 'ago' => $v->viewed_at->diffForHumans(), 'ts' => $v->viewed_at->timestamp]))
                ->sortByDesc('ts')->take(15)->map(fn (array $v): array => array_diff_key($v, ['ts' => true]))->values(),
            // S22.2 Agreements signed in the app (pilot agreements, commitment letters, idea and advisor agreements).
            'agreements' => LegalDocument::where('venture_id', $venture->id)->where('status', 'signed')->latest('completed_at')->get()
                ->map(fn (LegalDocument $d): array => ['id' => $d->id, 'title' => $d->title, 'signedOn' => $d->completed_at?->format('j M Y')])->values(),
            'limits' => ['maxMb' => DocumentStorage::MAX_KILOBYTES / 1024, 'extensions' => DocumentStorage::ALLOWED_EXTENSIONS],
        ]);
    }

    public function storeFolder(Request $request, Venture $venture): RedirectResponse
    {
        Gate::authorize('update', $venture);
        $data = $request->validate(['name' => ['required', 'string', 'max:80', Rule::unique('data_room_folders')->where('venture_id', $venture->id)]]);
        $venture->folders()->create(['name' => $data['name'], 'position' => (int) $venture->folders()->max('position') + 1]);

        return back();
    }

    public function updateFolder(Request $request, Venture $venture, DataRoomFolder $folder): RedirectResponse
    {
        Gate::authorize('update', $venture);
        abort_unless($folder->venture_id === $venture->id, 404);
        abort_if($folder->is_default, 422, 'Default folders cannot be renamed.');
        $data = $request->validate(['name' => ['required', 'string', 'max:80', Rule::unique('data_room_folders')->where('venture_id', $venture->id)->ignore($folder->id)]]);
        $folder->update($data);

        return back();
    }

    public function destroyFolder(Venture $venture, DataRoomFolder $folder): RedirectResponse
    {
        Gate::authorize('update', $venture);
        abort_unless($folder->venture_id === $venture->id, 404);

        if ($folder->is_default) {
            return back()->withErrors(['folder' => 'Default folders cannot be removed.']);
        }
        if ($folder->documents()->exists()) {
            return back()->withErrors(['folder' => 'Move or delete the files in this folder first.']);
        }
        $folder->delete();

        return back();
    }

    public function updateNda(Request $request, Venture $venture): RedirectResponse
    {
        Gate::authorize('update', $venture);
        $data = $request->validate(['nda_required' => ['required', 'boolean'], 'nda_text' => ['nullable', 'required_if:nda_required,true', 'string', 'min:50', 'max:5000']]);

        $before = ['nda_required' => $venture->nda_required];
        $venture->update(['nda_required' => (bool) $data['nda_required'], 'nda_text' => $data['nda_text'] ?? $venture->nda_text]);
        app(RecordAuditEvent::class)->handle('data_room.nda_changed', $venture, $before, ['nda_required' => $venture->nda_required]);

        return back();
    }

    /** The NDA page shown to a non-founder before their first download. */
    public function showNda(Request $request, Venture $venture): Response
    {
        Gate::authorize('view', $venture);
        $user = $this->user($request);
        $pending = OneTimeCode::where('user_id', $user->id)->where('purpose', OneTimeCode::NDA)->whereNull('consumed_at')
            ->where('expires_at', '>', now())->latest('id')->first();

        return Inertia::render('ventures/nda', [
            'venture' => ['slug' => $venture->slug, 'name' => $venture->name],
            'ndaText' => $venture->nda_text ?? self::DEFAULT_NDA,
            'version' => substr($venture->ndaHash(), 0, 8),
            'accepted' => NdaAcceptance::where('venture_id', $venture->id)->where('user_id', $user->id)->where('nda_hash', $venture->ndaHash())->exists(),
            'mobile' => $user->mobile === null ? null : MobileNumber::mask($user->mobile),
            'codeSent' => $pending === null ? null : ['channel' => $pending->channel, 'at' => $pending->created_at->format('H:i')],
            'back' => $request->query('back'),
        ]);
    }

    /** Sends the one-time code that confirms the NDA (decision 3: WhatsApp, or SMS). */
    public function sendNdaCode(Request $request, Venture $venture, SendOneTimeCode $send): RedirectResponse
    {
        Gate::authorize('view', $venture);
        $data = $request->validate(['channel' => ['nullable', Rule::in(['whatsapp', 'sms'])]]);
        $send->handle($this->user($request), OneTimeCode::NDA, $data['channel'] ?? null);

        return back()->with('status', 'nda-code-sent');
    }

    /** Accepting needs the tick and the code. The NDA text, its version, IP, browser and time are kept. */
    public function acceptNda(Request $request, Venture $venture, VerifyOneTimeCode $verify): RedirectResponse
    {
        Gate::authorize('view', $venture);
        $request->validate(['agree' => ['accepted'], 'code' => ['required', 'digits:6']]);
        $user = $this->user($request);
        $code = OneTimeCode::where('user_id', $user->id)->where('purpose', OneTimeCode::NDA)->whereNull('consumed_at')->latest('id')->first();
        $verify->handle($user, OneTimeCode::NDA, (string) $request->input('code'));

        $acceptance = NdaAcceptance::firstOrCreate(
            ['venture_id' => $venture->id, 'user_id' => $user->id, 'nda_hash' => $venture->ndaHash()],
            [
                'accepted_at' => now(), 'nda_text' => $venture->nda_text ?? self::DEFAULT_NDA,
                'ip_address' => $request->ip(), 'user_agent' => mb_substr((string) $request->userAgent(), 0, 255), 'code_channel' => $code?->channel,
            ],
        );
        app(RecordAuditEvent::class)->handle('data_room.nda_accepted', $venture, [], ['version' => substr($acceptance->nda_hash, 0, 8), 'channel' => $acceptance->code_channel]);

        $back = (string) $request->input('back', '');

        return str_starts_with($back, '/') && ! str_starts_with($back, '//') ? redirect($back)->with('status', 'nda-accepted') : back()->with('status', 'nda-accepted');
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
