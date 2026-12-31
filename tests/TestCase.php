<?php

namespace Tests;

use App\Modules\Ventures\Models\Document;
use App\Modules\Ventures\Models\Venture;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * S64 Put a document in every required data-room folder that is still empty, so a venture can be sent to HQ.
     */
    protected function fillRequiredFolders(Venture $venture): void
    {
        $venture->ensureDefaultFolders();
        foreach ($venture->folders()->whereIn('name', $venture->missingRequiredFolders())->get() as $folder) {
            Document::create([
                'documentable_type' => $venture->getMorphClass(), 'documentable_id' => $venture->id, 'folder_id' => $folder->id,
                'uploaded_by' => $venture->created_by, 'disk' => 'documents', 'path' => 'test/'.$folder->id.'.pdf',
                'original_name' => $folder->name.'.pdf', 'mime_type' => 'application/pdf', 'size' => 1024, 'checksum' => hash('sha256', 'f'.$folder->id),
            ]);
        }
    }
}
