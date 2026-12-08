<?php

declare(strict_types=1);

it('uses the same photo widths in Wrangler and the API', function (): void {
    $wrangler = json_decode((string) file_get_contents(base_path('deploy/cloudflare/wrangler.jsonc')), true, flags: JSON_THROW_ON_ERROR);

    expect($wrangler['vars']['IMAGE_WIDTHS'])->toBe(implode(',', config()->array('files.r2_image_widths')));
});
