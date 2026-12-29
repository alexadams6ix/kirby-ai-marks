<?php

use Imagera\AiMarks\AiMark;
use Imagera\AiMarks\Status;
use Kirby\Cms\App;
use Kirby\Cms\File;
use Kirby\Filesystem\File as Asset;

load([
    'Imagera\AiMarks\AiMark' => 'classes/AiMark.php',
    'Imagera\AiMarks\PictureNotes' => 'classes/PictureNotes.php',
    'Imagera\AiMarks\Status' => 'classes/Status.php',
], __DIR__);

$translations = require __DIR__ . '/translations.php';
// The Panel looks up words of its own only in its exact language. A list by language also serves "es_ES" and all others.
$words = fn (string $name): array => array_map(fn (array $language) => $language["imagera.ai-marks.$name"], $translations);

App::plugin('imagera/ai-marks', [
    'options' => [
        // Read the note when a picture is uploaded or replaced.
        'onUpload' => true,
        // The language of the label on a site without languages, for example 'de'.
        'language' => 'en',
    ],
    'fileMethods' => [
        /** What the file itself says right now, or null. `$file->aiStatus()` is the field an editor can change. */
        'aiMark' => fn (): ?AiMark => Status::read($this),
        /** "Made with AI" or "Changed with AI" in the visitor's language, or null. */
        'aiLabel' => fn (): ?string => Status::label($this),
    ],
    'hooks' => [
        'file.create:before' => function (File $file, Asset $upload): void {
            option('imagera.ai-marks.onUpload') && Status::calmly(fn () => Status::look($file, $upload));
        },
        'file.replace:before' => function (File $file, Asset $upload): void {
            option('imagera.ai-marks.onUpload') && Status::calmly(fn () => Status::look($file, $upload));
        },
        'file.create:after' => fn (File $file) => option('imagera.ai-marks.onUpload')
            ? Status::calmly(fn () => Status::keep($file), $file)
            : $file,
        'file.replace:after' => fn (File $newFile) => option('imagera.ai-marks.onUpload')
            ? Status::calmly(fn () => Status::renew($newFile), $newFile)
            : $newFile,
        'file.update:after' => fn (File $newFile, File $oldFile) => Status::calmly(
            fn () => Status::decided($newFile, $oldFile),
            $newFile
        ),
    ],
    'blueprints' => [
        'fields/ai-status' => [
            'type' => 'select',
            'translate' => false,
            'label' => $words('label'),
            'options' => array_map(
                fn (string $status) => ['value' => $status, 'text' => $words($status)],
                ['generated', 'altered', 'none']
            ),
        ],
    ],
    'snippets' => [
        'ai-label' => __DIR__ . '/snippets/ai-label.php',
    ],
    'translations' => $translations,
    'commands' => [
        'ai-marks:scan' => [
            'description' => 'Reads the AI marks of all pictures that are on the site already',
            'args' => [
                'save' => [
                    'longPrefix' => 'save',
                    'description' => 'Set the status. Without it, the command only shows what it finds',
                    'noValue' => true,
                ],
            ],
            'command' => static function ($cli): void {
                $save = (bool) $cli->arg('save');
                $scan = Status::scan($cli->kirby(), $save);
                $lines = 0;
                foreach ($scan as $id => $line) {
                    $cli->out("$id: $line");
                    $lines++;
                }
                $failed = $scan->getReturn();
                $cli->success($lines - $failed . ' pictures with a mark' . ($save ? '' : '. Nothing was changed, --save sets the status'));
                if ($failed) {
                    throw new RuntimeException("$failed pictures were left out, see above");
                }
            },
        ],
    ],
]);
