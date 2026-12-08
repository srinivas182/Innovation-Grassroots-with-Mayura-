<?php

namespace App\Modules\Ventures\Documents;

use App\Models\User;
use App\Modules\Ventures\Models\DataRoomFolder;
use App\Modules\Ventures\Models\Document;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Stores and serves private files. Files are never public: downloads go through
 * the app after a permission check, using links that expire after 5 minutes.
 */
class DocumentStorage
{
    public const MAX_KILOBYTES = 20480;

    public const ALLOWED_EXTENSIONS = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'png', 'jpg', 'jpeg'];

    public const LINK_MINUTES = 5;

    public function __construct(private readonly Watermarker $watermarker) {}

    public static function disk(): string
    {
        return (string) config('filesystems.documents_disk', 'documents');
    }

    /** @return list<string> */
    public static function rules(): array
    {
        return ['required', 'file', 'max:'.self::MAX_KILOBYTES, 'mimes:'.implode(',', self::ALLOWED_EXTENSIONS)];
    }

    public function store(UploadedFile $file, Model $owner, User $uploader, ?DataRoomFolder $folder = null): Document
    {
        $disk = self::disk();
        // S10.1 The stored name uses the type read from the file's content, never only the name the uploader chose.
        $guessed = strtolower((string) $file->guessExtension());
        $claimed = strtolower($file->getClientOriginalExtension());
        $extension = in_array($guessed, self::ALLOWED_EXTENSIONS, true) ? $guessed : (in_array($claimed, self::ALLOWED_EXTENSIONS, true) ? $claimed : 'bin');
        $directory = Str::snake(class_basename($owner)).'/'.$owner->getKey();
        $path = $file->storeAs($directory, Str::uuid()->toString().'.'.$extension, ['disk' => $disk]);

        if ($path === false) {
            throw new \RuntimeException('The file could not be stored.');
        }

        return Document::create([
            'documentable_type' => $owner->getMorphClass(),
            'documentable_id' => $owner->getKey(),
            'folder_id' => $folder?->id,
            'uploaded_by' => $uploader->id,
            'disk' => $disk,
            'path' => $path,
            'original_name' => Str::limit(basename($file->getClientOriginalName()), 200, ''),
            'mime_type' => (string) $file->getMimeType(),
            'size' => (int) $file->getSize(),
            'checksum' => (string) hash_file('sha256', $file->getRealPath()),
        ]);
    }

    public function temporaryLink(Document $document): string
    {
        return URL::temporarySignedRoute('ventures.documents.download', now()->addMinutes(self::LINK_MINUTES), ['document' => $document->id]);
    }

    /**
     * Sends a file. With $mark (data-room downloads by investors) the file carries the viewer's
     * name, email and the time, and is named for them; $onMarked receives the result to log.
     *
     * @param  (callable(Watermarked): mixed)|null  $onMarked
     */
    public function download(Document $document, User $viewer, bool $mark = false, ?callable $onMarked = null): StreamedResponse
    {
        $contents = Storage::disk($document->disk)->get($document->path);
        abort_if($contents === null, 404);

        $result = $mark ? $this->watermarker->apply($document, $contents, $viewer, now()) : new Watermarked($contents, $document->original_name, false);
        if ($onMarked !== null) {
            $onMarked($result);
        }
        $body = $result->contents;

        return response()->streamDownload(fn () => print ($body), $result->fileName, [
            'Content-Type' => $document->mime_type,
            'Content-Length' => (string) strlen($body),
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function delete(Document $document): void
    {
        Storage::disk($document->disk)->delete($document->path);
        $document->delete();
    }
}
