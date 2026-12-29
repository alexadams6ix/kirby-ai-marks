<?php

declare(strict_types=1);

namespace Imagera\AiMarks;

use Closure;
use Generator;
use Kirby\Cms\App;
use Kirby\Cms\File;
use Kirby\Cms\Page;
use Kirby\Cms\Site;
use Kirby\Filesystem\File as Asset;
use Kirby\Toolkit\I18n;
use Throwable;

/**
 * The AI status of a picture in its content file.
 *
 * `aistatus` is `generated`, `altered` or `none`. `aisource` says where this plugin read it, and stays empty when an
 * editor has set the status. Both belong to the picture and not to a translation, so they stand in the default language.
 */
final class Status
{
    /** What stood in the file that is being uploaded: Kirby may shrink it before it is saved, and that removes the note. */
    private static ?AiMark $uploaded = null;

    /** An upload never fails because of this plugin: whatever goes wrong is written to the error log. */
    public static function calmly(Closure $step, ?File $file = null): ?File
    {
        try {
            return $step() ?? $file;
        } catch (Throwable $error) {
            error_log('AI Marks: ' . $error->getMessage());

            return $file;
        }
    }

    public static function look(File $file, Asset $upload): void
    {
        self::$uploaded = null;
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
        $status = self::value($file, 'aistatus');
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

        return $mark && self::value($file, 'aistatus') === '' ? self::write($file, $mark->status, $mark->source) : $file;
    }

    /** For a picture that takes the place of another: what was read from the old one no longer holds. */
    public static function renew(File $file): File
    {
        if ($mark = self::uploaded($file)) {
            return self::write($file, $mark->status, $mark->source);
        }

        return self::value($file, 'aisource') === '' ? $file : self::write($file, null, null);
    }

    /** After an editor has changed the status, it no longer comes from the picture. */
    public static function decided(File $new, File $old): File
    {
        $status = self::value($new, 'aistatus');
        $source = self::value($new, 'aisource');
        $byHand = $status !== self::value($old, 'aistatus') && $source !== '' && $source === self::value($old, 'aisource');

        return $byHand ? self::write($new, $status, null) : $new;
    }

    /**
     * All pictures of the site, its pages, drafts and users: the id of each marked one, and what was found.
     *
     * @return Generator<string, string, void, int> At the end, how many pictures could not be read or saved
     */
    public static function scan(App $kirby, bool $save = false): Generator
    {
        $failed = 0;
        foreach (self::models($kirby) as $model) {
            foreach ($model->images() as $file) {
                try {
                    if (!$mark = self::read($file)) {
                        continue;
                    }
                    $set = self::value($file, 'aistatus');
                    if ($save && $set === '') {
                        self::write($file, $mark->status, $mark->source);
                    }
                    yield $file->id() => "$mark->status ($mark->source)" . ($set === '' ? '' : ", stays \"$set\"");
                } catch (Throwable $error) {
                    $failed++;
                    yield $file->id() => 'left out. ' . $error->getMessage();
                }
            }
        }
        if ($save) {
            // Pages that Kirby has kept as finished HTML don't show the new labels.
            $kirby->cache('pages')->flush();
        }

        return $failed;
    }

    /** @return Generator<Site|Page|\Kirby\Cms\User> */
    private static function models(App $kirby): Generator
    {
        yield from self::branch($kirby->site());
        yield from $kirby->users();
    }

    private static function branch(Site|Page $model): Generator
    {
        yield $model;
        foreach ($model->childrenAndDrafts() as $page) {
            // A page remembers its files and subpages. The copy is forgotten after its turn, so large sites fit into memory.
            yield from self::branch(clone $page);
        }
    }

    /** @return list<?string> The codes of all languages, the default one first, or null for a site without languages */
    private static function languages(App $kirby): array
    {
        $default = $kirby->defaultLanguage()?->code();

        return $kirby->multilang() ? array_values(array_unique([$default, ...$kirby->languages()->codes()])) : [null];
    }

    /** What stands in a field, in the default language or else in the first one that has it. */
    private static function value(File $file, string $field): string
    {
        foreach (self::languages($file->kirby()) as $language) {
            $value = (string) $file->content($language)->get($field)->value();
            if ($value !== '') {
                return $value;
            }
        }

        return '';
    }

    private static function write(File $file, ?string $status, ?string $source): File
    {
        $fields = ['aistatus' => $status, 'aisource' => $source];
        $none = ['aistatus' => null, 'aisource' => null];
        $languages = self::languages($file->kirby());
        $changes = $file->version('changes');
        foreach ($languages as $i => $language) {
            // Kirby copies fields into a translation that is saved, and there an old status would win.
            if ($i > 0 && $file->version('latest')->exists($language)) {
                $file = $file->save($none, $language);
            }
            // An editor's unsaved changes would bring the old status back. While somebody else works on them they stay.
            if ($changes->exists($language ?? 'default') && !$changes->isLocked('*')) {
                $file->version('changes')->update($i > 0 ? $none : $fields, $language ?? 'default');
            }
        }

        // save() writes these two fields and nothing else: no form, no permissions, no hooks.
        return $file->save($fields, $languages[0]);
    }
}
