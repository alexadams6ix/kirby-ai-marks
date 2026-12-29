<?php
/** @var ?Kirby\Cms\File $file A page without a picture gives null */
if ($label = ($file ?? null)?->aiLabel()): ?>
<span class="ai-label"><?= esc($label) ?></span>
<?php endif ?>
