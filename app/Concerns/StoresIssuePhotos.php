<?php

namespace App\Concerns;

use Illuminate\Support\Facades\Storage;

/** Saves the photos of an issue, sent by the browser as data URLs. */
trait StoresIssuePhotos
{
    /**
     * @param  list<string>  $dataUrls
     * @return list<string>
     */
    private function storePhotos(array $dataUrls): array
    {
        $paths = [];
        foreach ($dataUrls as $url) {
            if (! preg_match('#^data:image/(jpeg|png|webp);base64,(.+)$#', $url, $m)) {
                continue;
            }
            $bytes = base64_decode($m[2], true);
            if ($bytes === false || strlen($bytes) > 4 * 1024 * 1024) {
                continue;
            }
            $path = 'issues/'.bin2hex(random_bytes(12)).'.'.($m[1] === 'jpeg' ? 'jpg' : $m[1]);
            Storage::disk('public')->put($path, $bytes);
            $paths[] = $path;
        }

        return $paths;
    }
}
