<?php

use Imagera\AiMarks\AiMark;
use Imagera\AiMarks\Status;
use Kirby\Cms\App;
use Kirby\Cms\File;

load([
    'Imagera\AiMarks\AiMark' => 'classes/AiMark.php',
    'Imagera\AiMarks\PictureNotes' => 'classes/PictureNotes.php',
    'Imagera\AiMarks\Status' => 'classes/Status.php',
], __DIR__);

App::plugin('imagera/ai-marks', [
    'options' => [
        // Read the note when a picture is uploaded or replaced.
        'onUpload' => true,
    ],
    'fileMethods' => [
        /** What the file itself says right now, or null. `$file->aiStatus()` is the field an editor can change. */
        'aiMark' => fn (): ?AiMark => Status::read($this),
    ],
    'hooks' => [
        'file.create:after' => fn (File $file) => option('imagera.ai-marks.onUpload') ? Status::keep($file) : $file,
        'file.replace:after' => fn (File $newFile) => option('imagera.ai-marks.onUpload') ? Status::renew($newFile) : $newFile,
    ],
    'blueprints' => [
        'fields/ai-status' => __DIR__ . '/blueprints/fields/ai-status.yml',
    ],
    'snippets' => [
        'ai-label' => __DIR__ . '/snippets/ai-label.php',
    ],
    'translations' => require __DIR__ . '/translations.php',
    'commands' => [
        'ai-marks:scan' => [
            'description' => 'Reads the AI marks of all pictures that are on the site already',
            'args' => [
                'dry-run' => [
                    'longPrefix' => 'dry-run',
                    'description' => 'Only show what was found',
                    'noValue' => true,
                ],
            ],
            'command' => static function ($cli): void {
                $dry = (bool) $cli->arg('dry-run');
                $found = Status::scan($cli->kirby(), $dry);
                foreach ($found as $id => $line) {
                    $cli->out("$id: $line");
                }
                $cli->success(count($found) . ' pictures with a mark' . ($dry ? ', nothing was changed' : ''));
            },
        ],
    ],
]);
