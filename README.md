# AI Marks for Kirby

Many programs that make pictures with AI write that into the file. This plugin reads the note when a picture is uploaded, keeps it as a field of the file, and gives you a label for your templates. Nobody has to remember which picture came from where.

For Kirby 5 (PHP 8.2 or newer) and Kirby 6 (PHP 8.3 or newer).

## What it reads

| Mark | Who writes it |
|---|---|
| Content Credentials (C2PA) | OpenAI, Google, Seedream, FLUX, Ideogram, Recraft and others |
| IPTC photo metadata, "digital source type" | Meta, imagera.ai and others who follow the photo metadata standard |
| Settings of Stable Diffusion programs, ComfyUI workflows | The programs people run on their own computer |
| The AIGC label of the Chinese standard GB 45438-2025 | Qwen and others in China |

It reads JPEG, PNG, WebP and AVIF. The result is `generated` for a picture made with AI, or `altered` for a photo or drawing that was changed with AI.

## Install

Download this repository and put it into `site/plugins/ai-marks`, or use Git:

```bash
git submodule add https://github.com/alexadams6ix/kirby-ai-marks.git site/plugins/ai-marks
```

There is nothing to set up. From now on every uploaded or replaced picture is read.

For the pictures that are on your site already, with the [Kirby CLI](https://github.com/getkirby/cli):

```bash
kirby ai-marks:scan          # only shows what it finds
kirby ai-marks:scan --save   # sets the status
```

The scan never changes a status that is there already.

## Show the label

```php
<?php foreach ($page->images() as $image): ?>
<figure>
  <?= $image->resize(1200)->html(['alt' => $image->alt()]) ?>
  <?php snippet('ai-label', ['file' => $image]) ?>
</figure>
<?php endforeach ?>
```

The snippet writes `<span class="ai-label">Made with AI</span>` or "Changed with AI", and nothing for all other pictures. The words come in English, German, French, Spanish, Italian and Dutch, and follow the language of the page. If your site has only one language, say which in `site/config/config.php`:

```php
return [
    'imagera.ai-marks.language' => 'de',
];
```

For your own wording or markup, put a file `site/snippets/ai-label.php` into your site: Kirby takes yours instead.

The label matters because the small pictures Kirby makes for your pages don't carry the note any more. Only the original does.

## Let editors correct it

Add the field to your file blueprint, for example `site/blueprints/files/default.yml`:

```yaml
fields:
  aistatus: fields/ai-status
```

Editors can then choose "Made with AI", "Changed with AI" or "No AI". On a site with several languages they do it in the default language, and it counts for all. In a files section, `info: "{{ file.aiStatus }}"` shows the status in the list.

## For your own code

| What | Gives you |
|---|---|
| `$file->aiStatus()` | the field: `generated`, `altered`, `none`, or empty |
| `$file->aiSource()` | the field that says where the plugin read it, for example `Content Credentials`. Empty when an editor has set the status |
| `$file->aiLabel()` | the words of the label, for example `Made with AI`, or `null` |
| `$file->aiMark()` | what the file itself says right now: an object with `status` and `source`, or `null` |
| `$page->images()->filterBy('aistatus', 'generated')` | all pictures made with AI |

To read nothing on upload, set `'imagera.ai-marks.onUpload' => false` in your `config.php`.

## What it cannot do

- **A picture without a mark can still be made with AI.** Screenshots, messengers, social networks and many editors remove the notes from a file. This plugin does not guess from the pixels.
- A mark is a statement of whoever wrote the file. The signature of Content Credentials is not checked.
- While another editor has unsaved changes open for the same file, their version wins when they save it.
- If the pictures are shrunk before they reach Kirby, the note is gone. When Kirby itself shrinks them on upload (`create` in the file blueprint), the plugin reads them before that.
- It is an aid, not legal advice. What you have to label depends on where you publish and what the picture shows.

The plugin sends nothing anywhere. It opens the file, reads the notes and leaves the picture as it is.

## Tests

`phpunit` runs the reader on small pictures built byte by byte. With `KIRBY_SITE` set to a folder where Composer has installed `getkirby/cms` and `getkirby/cli`, it also uploads, replaces and scans pictures in a real Kirby. GitHub does that for Kirby 5 and 6 on each push.

## Who makes this

The team behind [Imagera](https://imagera.ai), an AI studio for pictures and videos. You need no account for the plugin. The code was written with AI assistance (Claude Code). Questions and wrong results: please open an issue.

MIT license, see [LICENSE](LICENSE).
