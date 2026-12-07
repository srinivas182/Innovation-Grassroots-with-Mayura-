<?php

namespace App\Modules\Ecosystem\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Ecosystem\Models\Media;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/** Media library: public images for pages. */
class MediaController extends Controller
{
    public function index(): Response
    {
        Gate::authorize('staff');

        return Inertia::render('admin/media/index', [
            'media' => Media::latest('id')->limit(200)->get()->map(fn (Media $m): array => [
                'id' => $m->id, 'name' => $m->original_name, 'alt' => $m->alt, 'url' => $m->url(), 'size' => $m->size,
            ]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('staff');
        $data = $request->validate([
            'file' => ['required', 'image', 'mimes:png,jpg,jpeg,webp', 'max:5120'],
            'alt' => ['required', 'string', 'max:200'],
        ], ['alt.required' => 'Describe the image for people using screen readers.']);

        /** @var UploadedFile $file */
        $file = $request->file('file');
        $path = $file->storeAs('media', Str::uuid()->toString().'.'.strtolower($file->extension()), ['disk' => 'public']);
        /** @var User $user */
        $user = $request->user();

        Media::create([
            'path' => (string) $path, 'original_name' => Str::limit(basename($file->getClientOriginalName()), 200, ''),
            'alt' => $data['alt'], 'mime_type' => (string) $file->getMimeType(), 'size' => (int) $file->getSize(), 'uploaded_by' => $user->id,
        ]);

        return back()->with('status', 'media-uploaded');
    }

    public function destroy(Media $media): RedirectResponse
    {
        Gate::authorize('staff');
        Storage::disk('public')->delete($media->path);
        $media->delete();

        return back();
    }
}
