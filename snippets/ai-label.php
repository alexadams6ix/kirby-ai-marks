<?php
// A page without a picture gives null, and a snippet without a file gets the path of this template from Kirby.
if ($file instanceof Kirby\Cms\File && $label = $file->aiLabel()): ?>
<span class="ai-label"><?= esc($label) ?></span>
<?php endif ?>
