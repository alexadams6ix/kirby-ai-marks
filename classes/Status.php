<?php

declare(strict_types=1);

namespace Imagera\AiMarks;

use Kirby\Cms\App;
use Kirby\Cms\File;
use Kirby\Filesystem\File as Asset;
use Kirby\Toolkit\I18n;

/**
 * The AI status of a picture in its content file.
 *
 * `aistatus` is `generated`, `altered` or `none`. `aisource` says where this plugin read it, and stays empty when an
 * editor has set the status.
 */
final class Status
{
    /** What stood in the file that is being uploaded: Kirby may shrink it before it is saved, and that removes the note. */
    private static ?AiMark $uploaded = null;

    public static function look(File $file, Asset $upload): void
    {
        self::$uploaded = $file->type() === 'image' ? AiMark::read($upload->root()) : null;
    }

    private static function uploaded(File $file): ?AiMark
    {
        $mark = self::$uploaded ?? self::read($file);
        self::$uploaded = null;

        return $mark;
    }

    public static function label(File $file): ?string
    {
        $status = $file->content()->get('aistatus')->value();
        if (!in_array($status, ['generated', 'altered'], true)) {
            return null;
        }
        $kirby = $file->kirby();
        $code = $kirby->multilang() ? $kirby->language()->code() : (string) $kirby->option('imagera.ai-marks.language');
        $words = "imagera.ai-marks.$status";

        return I18n::translate($words, I18n::translate($words, null, substr($code, 0, 2)), $code);
    }

    public static function read(File $file): ?AiMark
    {
        return $file->type() === 'image' ? AiMark::read($file->root()) : null;
    }

    /** For a new picture: a status that somebody has set already stays. */
    public static function keep(File $file): File
    {
        $mark = self::uploaded($file);

        return $mark && $file->content()->get('aistatus')->isEmpty() ? self::write($file, $mark->status, $mark->source) : $file;
    }

    /** For a picture that takes the place of another: what was read from the old one no longer holds. */
    public static function renew(File $file): File
    {
        if ($mark = self::uploaded($file)) {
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
        foreach ([[$kirby->site()], $kirby->site()->index(true), $kirby->users()] as $models) {
            foreach ($models as $model) {
                foreach ($model->images() as $file) {
                    if (!$mark = self::read($file)) {
                        continue;
                    }
                    $set = $file->content()->get('aistatus');
                    $found[$file->id()] = "$mark->status ($mark->source)" . ($set->isEmpty() ? '' : ", stays \"$set\"");
                    if (!$dry && $set->isEmpty()) {
                        self::write($file, $mark->status, $mark->source);
                    }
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
