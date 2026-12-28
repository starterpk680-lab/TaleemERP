<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Inside the Android app the units vh/dvh/svh can be 0. A box (dialog) whose height is limited with them
 * opens as a thin strip there. So the shared dialog uses a share of the window (%), and no page sets its own.
 */
class DialogHeightTest extends TestCase
{
    public function test_no_dialog_gets_its_height_from_viewport_units(): void
    {
        $this->assertStringContainsString('max-h-[92%] overflow-y-auto', File::get(resource_path('js/components/ui/dialog.tsx')));
        foreach (File::allFiles(resource_path('js')) as $file) {
            preg_match_all('/<DialogContent\b[^>]*/', $file->getContents(), $tags);
            foreach ($tags[0] as $tag) {
                $this->assertDoesNotMatchRegularExpression('/(^|[\s"])(max-|min-)?h-\[[^\]]*vh/', $tag, $file->getRelativePathname());
            }
        }
    }
}
