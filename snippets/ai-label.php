<?php
/**
 * "Made with AI" or "Changed with AI", when the picture has that status.
 *
 * @var Kirby\Cms\File $file
 */
$status = $file->content()->get('aistatus')->value();
if (in_array($status, ['generated', 'altered'], true)): ?>
<span class="ai-label"><?= esc(t("imagera.ai-marks.$status")) ?></span>
<?php endif ?>
