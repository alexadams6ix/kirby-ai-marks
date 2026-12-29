<?php
/** @var Kirby\Cms\File $file */
if ($label = $file->aiLabel()): ?>
<span class="ai-label"><?= esc($label) ?></span>
<?php endif ?>
