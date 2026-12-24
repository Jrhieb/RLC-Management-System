<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ViewSyntaxTest extends TestCase
{
    public function test_every_view_compiles_to_valid_php(): void
    {
        $broken = [];
        foreach (File::allFiles(config('view.paths')[0]) as $file) {
            if (! str_ends_with($file->getFilename(), '.blade.php')) {
                continue;
            }
            try {
                token_get_all(Blade::compileString($file->getContents()), TOKEN_PARSE);
            } catch (\ParseError $error) {
                $broken[] = $file->getRelativePathname().': '.$error->getMessage();
            }
        }

        $this->assertSame([], $broken);
    }
}
