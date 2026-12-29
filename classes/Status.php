<?php

declare(strict_types=1);

namespace Imagera\AiMarks;

use Kirby\Cms\App;
use Kirby\Cms\File;
use Kirby\Cms\Files;

/**
 * The AI status of a picture in its content file.
 *
 * `aistatus` is `generated`, `altered` or `none`. `aisource` says where this plugin read it, and stays empty when an
 * editor has set the status.
 */
final class Status
{
    public static function read(File $file): ?AiMark
    {
        return $file->type() === 'image' ? AiMark::read($file->root()) : null;
    }

    /** For a new picture: a status that somebody has set already stays. */
    public static function keep(File $file): File
    {
        $mark = $file->content()->get('aistatus')->isEmpty() ? self::read($file) : null;

        return $mark ? self::write($file, $mark->status, $mark->source) : $file;
    }

    /** For a picture that takes the place of another: what was read from the old one no longer holds. */
    public static function renew(File $file): File
    {
        if ($mark = self::read($file)) {
            return self::write($file, $mark->status, $mark->source);
        }

        return $file->content()->get('aisource')->isEmpty() ? $file : self::write($file, '', '');
    }

    /**
     * All pictures of the site, its pages, drafts and users.
     *
     * @return array<string, string> What stands in each marked picture, by the picture's id
     */
    public static function scan(App $kirby, bool $dry = false): array
    {
        $found = [];
        $everywhere = [$kirby->site()->files(), $kirby->site()->index(true)->files(), $kirby->users()->files()];
        foreach ($everywhere as $files) {
            /** @var Files $files */
            foreach ($files as $file) {
                if (!$mark = self::read($file)) {
                    continue;
                }
                $set = $file->content()->get('aistatus');
                $found[$file->id()] = "$mark->status ($mark->source)" . ($set->isEmpty() ? '' : ", stays \"$set\"");
                if (!$dry) {
                    self::keep($file);
                }
            }
        }

        return $found;
    }

    private static function write(File $file, string $status, string $source): File
    {
        $kirby = $file->kirby();
        $language = $kirby->defaultLanguage()?->code();

        return $kirby->impersonate(
            'kirby',
            fn () => $file->update(['aistatus' => $status, 'aisource' => $source], $language)
        );
    }
}
