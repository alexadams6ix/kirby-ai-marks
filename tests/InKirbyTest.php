<?php

declare(strict_types=1);

namespace Imagera\AiMarks\Tests;

use Kirby\Cms\App;
use Kirby\Cms\File;
use Kirby\Cms\Page;
use Kirby\Filesystem\Dir;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/pictures.php';

/** The plugin in a real Kirby. KIRBY_SITE is a folder where Composer has installed getkirby/cms and getkirby/cli. */
final class InKirbyTest extends TestCase
{
    private static App $kirby;
    private static string $site;
    private Page $page;

    public static function setUpBeforeClass(): void
    {
        self::$site = (string) realpath((string) getenv('KIRBY_SITE'));
        if (!is_file(self::$site . '/vendor/autoload.php')) {
            self::markTestSkipped('Set KIRBY_SITE to run this in a real Kirby.');
        }
        require_once self::$site . '/vendor/autoload.php';
        Dir::make(self::$site . '/site/plugins');
        $link = self::$site . '/site/plugins/ai-marks';
        is_link($link) || symlink(dirname(__DIR__), $link);
        App::$enableWhoops = false;
        // The blueprint of the readme.
        $blueprints = [
            'files/default' => ['fields' => [
                'aistatus' => 'fields/ai-status',
                'mood' => ['type' => 'select', 'options' => ['calm']],
            ]],
            'files/small' => ['create' => ['width' => 20, 'format' => 'webp']],
        ];
        self::$kirby = new App(['roots' => ['index' => self::$site], 'blueprints' => $blueprints]);
    }

    protected function setUp(): void
    {
        self::fresh();
        $this->page = Page::create(['slug' => uniqid('p'), 'template' => 'note', 'draft' => false]);
    }

    private static function drawn(string $credentials = ''): string
    {
        $image = imagecreatetruecolor(80, 60);
        ob_start();
        imagepng($image);
        $png = (string) ob_get_clean();

        return $credentials === '' ? $png : substr($png, 0, 33) . chunk('caBX', credentials($credentials)) . substr($png, 33);
    }

    private static function upload(string $bytes, string $name): string
    {
        $path = sys_get_temp_dir() . '/' . uniqid() . $name;
        file_put_contents($path, $bytes);

        return $path;
    }

    private function add(string $bytes, string $name = 'fox.png', array $content = [], ?string $template = null): File
    {
        $file = ['source' => self::upload($bytes, $name), 'filename' => $name, 'content' => $content, 'template' => $template];

        return $this->page->createFile($file);
    }

    /** A Kirby that remembers nothing, as in the next request. */
    private static function fresh(): void
    {
        self::$kirby = self::$kirby->clone();
        self::$kirby->impersonate('kirby');
    }

    /** The file as the next request sees it. */
    private function again(string $name = 'fox.png'): File
    {
        self::fresh();

        return self::$kirby->page($this->page->id())->file($name);
    }

    public function testAnUploadedPictureGetsItsStatus(): void
    {
        $file = $this->add(self::drawn('trainedAlgorithmicMedia'));
        $this->assertSame('generated', $file->aiStatus()->value());
        $file = $this->again();
        $this->assertSame('generated', $file->aiStatus()->value());
        $this->assertSame('Content Credentials', $file->aiSource()->value());
        $this->assertSame('generated', $file->aiMark()->status);
    }

    public function testAPictureWithoutAMarkStaysAsItIs(): void
    {
        $file = $this->add(self::drawn(), 'photo.png', ['alt' => 'A harbour']);
        $this->assertTrue($file->aiStatus()->isEmpty());
        $this->assertNull($file->aiMark());
        $this->assertSame('A harbour', $this->again('photo.png')->alt()->value());
    }

    public function testWhatAnEditorHasSetStays(): void
    {
        $this->add(self::drawn('trainedAlgorithmicMedia'), 'fox.png', ['aistatus' => 'none']);
        $this->assertSame('none', $this->again()->aiStatus()->value());
    }

    public function testOtherFieldsStay(): void
    {
        $this->add(self::drawn('compositeWithTrainedAlgorithmicMedia'), 'fox.png', ['alt' => 'A fox']);
        $this->assertSame('altered', $this->again()->aiStatus()->value());
        $this->assertSame('A fox', $this->again()->alt()->value());
    }

    public function testAReplacedPictureIsReadAgain(): void
    {
        $file = $this->add(self::drawn('trainedAlgorithmicMedia'));
        $file->replace(self::upload(self::drawn(), 'photo.png'));
        $this->assertTrue($this->again()->aiStatus()->isEmpty());
        $this->again()->replace(self::upload(self::drawn('trainedAlgorithmicMedia'), 'fox2.png'));
        $this->assertSame('generated', $this->again()->aiStatus()->value());
    }

    public function testAStatusSetByHandStaysWhenThePictureIsReplaced(): void
    {
        $file = $this->add(self::drawn(), 'fox.png', ['aistatus' => 'altered']);
        $file->replace(self::upload(self::drawn(), 'photo.png'));
        $this->assertSame('altered', $this->again()->aiStatus()->value());
    }

    public function testOtherFilesAreLeftAlone(): void
    {
        $this->add('a,table,about,trainedAlgorithmicMedia', 'words.csv');
        $this->assertNull($this->again('words.csv')->aiMark());
    }

    public function testTheLabel(): void
    {
        $this->add(self::drawn('trainedAlgorithmicMedia'));
        $this->add(self::drawn(), 'photo.png');
        $label = fn (string $name) => trim((string) snippet('ai-label', ['file' => $this->again($name)], true));
        $this->assertSame('<span class="ai-label">Made with AI</span>', $label('fox.png'));
        $this->assertSame('', $label('photo.png'));
    }

    public function testTheLabelOnASiteWithOneLanguage(): void
    {
        $this->add(self::drawn('trainedAlgorithmicMedia'));
        $label = function (string $language): ?string {
            $kirby = self::$kirby->clone(['options' => ['imagera.ai-marks.language' => $language]]);

            return $kirby->page($this->page->id())->file('fox.png')->aiLabel();
        };
        $this->assertSame('Mit KI erstellt', $label('de'));
        $this->assertSame('Mit KI erstellt', $label('de-at'));
        $this->assertSame('Made with AI', $label('ja'));
    }

    public function testASiteWithSeveralLanguages(): void
    {
        $content = self::$site . '/content-' . uniqid();
        Dir::make($content);
        $kirby = self::$kirby->clone([
            'roots' => ['index' => self::$site, 'content' => $content],
            'languages' => [['code' => 'de', 'name' => 'Deutsch', 'default' => true], ['code' => 'fr', 'name' => 'Francais']],
        ]);
        $kirby->impersonate('kirby');
        // An editor who works in the second language.
        $kirby->setCurrentLanguage('fr');
        $page = Page::create(['slug' => 'seite', 'template' => 'note', 'draft' => false]);
        $path = self::upload(self::drawn('trainedAlgorithmicMedia'), 'fox.png');
        $file = $page->createFile(['source' => $path, 'filename' => 'fox.png', 'content' => ['alt' => 'Un renard']]);
        $this->assertSame('generated', $file->aiStatus()->value());
        $written = array_map('basename', glob($file->root() . '*.txt'));
        $this->assertContains('fox.png.de.txt', $written);
        $this->assertStringContainsString('generated', file_get_contents($file->root() . '.de.txt'));
        $label = function (string $language) use ($kirby): ?string {
            $kirby->setCurrentLanguage($language);

            return $kirby->page('seite')->file('fox.png')->aiLabel();
        };
        $this->assertSame('Mit KI erstellt', $label('de'));
        $this->assertSame('Créé avec l’IA', $label('fr'));
        $this->assertSame('Un renard', $kirby->page('seite')->file('fox.png')->alt()->value());

        // Kirby copies fields without a blueprint into a translation when it is saved.
        $next = function (string $language) use (&$kirby): File {
            $kirby = $kirby->clone();
            $kirby->impersonate('kirby');
            $kirby->setCurrentLanguage($language);

            return $kirby->page('seite')->file('fox.png');
        };
        $next('fr')->version('latest')->save(['alt' => 'Le renard', 'aistatus' => 'generated', 'aisource' => 'Content Credentials'], 'fr');
        $next('fr')->replace(self::upload(self::drawn(), 'photo.png'));
        foreach (['de', 'fr'] as $language) {
            $this->assertTrue($next($language)->aiStatus()->isEmpty(), $language);
            $this->assertTrue($next($language)->aiSource()->isEmpty(), $language);
            $this->assertNull($next($language)->aiLabel(), $language);
        }
        $this->assertSame('Le renard', $next('fr')->alt()->value());
    }

    public function testAPictureThatKirbyShrinksDuringTheUpload(): void
    {
        $file = $this->add(self::drawn('trainedAlgorithmicMedia'), 'fox.png', [], 'small');
        $this->assertSame('fox.webp', $file->filename());
        $this->assertSame(20, $file->width());
        $this->assertNull($file->aiMark());
        $this->assertSame('generated', $this->again('fox.webp')->aiStatus()->value());
        $this->assertSame('Content Credentials', $this->again('fox.webp')->aiSource()->value());
        // The next upload does not inherit it.
        $this->add(self::drawn(), 'photo.png', [], 'small');
        $this->assertTrue($this->again('photo.webp')->aiStatus()->isEmpty());
    }

    public function testThumbsLoseTheMark(): void
    {
        $file = $this->add(self::drawn('trainedAlgorithmicMedia'));
        $thumb = $file->resize(20)->save();
        $this->assertFileExists($thumb->root());
        $this->assertNull(\Imagera\AiMarks\AiMark::read($thumb->root()));
    }

    public function testTheFieldBlueprint(): void
    {
        $file = $this->add(self::drawn('trainedAlgorithmicMedia'));
        $props = \Kirby\Form\Form::for($file)->fields()->get('aistatus')->toArray();
        $this->assertSame('select', $props['type']);
        $this->assertSame('AI in this picture', $props['label']);
        $this->assertSame(['generated', 'altered', 'none'], array_column($props['options'], 'value'));
        $this->assertSame(['Made with AI', 'Changed with AI', 'No AI'], array_column($props['options'], 'text'));
    }

    public function testTheFieldInOtherLanguagesOfThePanel(): void
    {
        $file = $this->add(self::drawn());
        foreach (['de' => 'KI in diesem Bild', 'es_ES' => 'IA en esta imagen', 'es_419' => 'IA en esta imagen', 'pl' => 'AI in this picture'] as $code => $label) {
            self::$kirby->setCurrentTranslation($code);
            $this->assertSame($label, \Kirby\Form\Form::for($file)->fields()->get('aistatus')->toArray()['label'], $code);
        }
        self::$kirby->setCurrentTranslation('en');
    }

    public function testNothingButTheStatusIsWritten(): void
    {
        $told = [];
        self::$kirby->extend(['hooks' => ['file.update:before' => function () use (&$told): void {
            $told[] = 'update';
        }]]);
        // Written past the form, which would empty it.
        $this->add(self::drawn())->version('latest')->save(['mood' => 'an option that is gone']);
        $this->again()->replace(self::upload(self::drawn('trainedAlgorithmicMedia'), 'fox2.png'));
        $this->assertSame([], $told);
        $this->assertSame('an option that is gone', $this->again()->mood()->value());
        $this->assertSame('generated', $this->again()->aiStatus()->value());
    }

    public function testTheSourceGoesWhenAnEditorDecides(): void
    {
        $file = $this->add(self::drawn('trainedAlgorithmicMedia'))->update(['alt' => 'A fox']);
        $this->assertSame('Content Credentials', $this->again()->aiSource()->value());
        $this->again()->update(['aistatus' => 'altered']);
        $this->assertTrue($this->again()->aiSource()->isEmpty());
        $this->again()->replace(self::upload(self::drawn(), 'photo.png'));
        $this->assertSame('altered', $this->again()->aiStatus()->value());
        $this->assertSame('A fox', $this->again()->alt()->value());
    }

    public function testUnsavedChangesDoNotBringTheOldStatusBack(): void
    {
        $this->add(self::drawn('trainedAlgorithmicMedia'));
        $file = $this->again();
        $file->version('changes')->save([...$file->content()->toArray(), 'alt' => 'Typed, not saved']);
        $this->again()->replace(self::upload(self::drawn(), 'photo.png'));
        $this->again()->version('changes')->publish();
        $this->assertTrue($this->again()->aiStatus()->isEmpty());
        $this->assertTrue($this->again()->aiSource()->isEmpty());
        $this->assertSame('Typed, not saved', $this->again()->alt()->value());

        $file = $this->again();
        $file->version('changes')->save([...$file->content()->toArray(), 'alt' => 'Typed again']);
        $this->again()->replace(self::upload(self::drawn('trainedAlgorithmicMedia'), 'fox2.png'));
        $this->again()->version('changes')->publish();
        $this->assertSame('generated', $this->again()->aiStatus()->value());
        $this->assertSame('Typed again', $this->again()->alt()->value());
    }

    public function testTheChangesOfSomebodyElseStayTheirs(): void
    {
        $this->add(self::drawn());
        $editor = self::$kirby->users()->create(['email' => uniqid() . '@example.com', 'role' => 'admin', 'password' => uniqid('test-')]);
        $this->again();
        self::$kirby->impersonate($editor->id());
        $file = self::$kirby->page($this->page->id())->file('fox.png');
        $file->version('changes')->save(['alt' => 'Typed by somebody else']);
        $this->again()->replace(self::upload(self::drawn('trainedAlgorithmicMedia'), 'fox2.png'));
        $file = $this->again();
        $this->assertSame('generated', $file->aiStatus()->value());
        $this->assertTrue($file->version('changes')->isLocked());
        $this->assertSame($editor->id(), $file->version('changes')->read()['lock']);
        $this->assertSame('Typed by somebody else', $file->version('changes')->read()['alt']);
    }

    public function testAFaultOfThePluginDoesNotStopAnUpload(): void
    {
        $log = ini_set('error_log', '/dev/null');
        $file = $this->add(self::drawn());
        $this->assertSame($file, \Imagera\AiMarks\Status::calmly(fn () => throw new \LogicException('a fault'), $file));
        ini_set('error_log', (string) $log);
    }

    public function testAPageWithoutAPicture(): void
    {
        $this->assertSame('', trim((string) snippet('ai-label', ['file' => null], true)));
        $this->assertSame('', trim((string) snippet('ai-label', [], true)));
    }

    public function testPagesKeptAsHtmlAreMadeAgain(): void
    {
        file_put_contents($this->page->root() . '/old.png', self::drawn('trainedAlgorithmicMedia'));
        $kirby = self::$kirby->clone(['options' => ['cache.pages' => ['active' => true, 'type' => 'memory']]]);
        $kirby->cache('pages')->set('home', 'kept');
        iterator_to_array(\Imagera\AiMarks\Status::scan($kirby));
        $this->assertSame('kept', $kirby->cache('pages')->get('home'));
        iterator_to_array(\Imagera\AiMarks\Status::scan($kirby, true));
        $this->assertNull($kirby->cache('pages')->get('home'));
    }

    public function testTheCommandReadsWhatIsThereAlready(): void
    {
        // Copied by hand, so no hook has seen them.
        file_put_contents($this->page->root() . '/old.png', self::drawn('trainedAlgorithmicMedia'));
        file_put_contents($this->page->root() . '/mine.png', self::drawn('trainedAlgorithmicMedia'));
        file_put_contents($this->page->root() . '/mine.png.txt', 'Aistatus: none');
        file_put_contents(self::$site . '/content/site.png', self::drawn('trainedAlgorithmicMedia'));
        $user = self::$kirby->users()->create(['email' => uniqid() . '@example.com', 'role' => 'admin', 'password' => uniqid('test-')]);
        file_put_contents($user->root() . '/portrait.png', self::drawn('compositeWithTrainedAlgorithmicMedia'));
        $draft = Page::create(['slug' => uniqid('d'), 'template' => 'note']);
        file_put_contents($draft->root() . '/draft.png', self::drawn('trainedAlgorithmicMedia'));
        file_put_contents($this->page->root() . '/shut.png', self::drawn('trainedAlgorithmicMedia'));
        file_put_contents($this->page->root() . '/shut.png.txt', 'Alt: Nobody may write here');
        chmod($this->page->root() . '/shut.png.txt', 0444);
        $run = function (string $options, int $expected = 0): string {
            exec('cd ' . escapeshellarg(self::$site) . " && vendor/bin/kirby ai-marks:scan $options 2>&1", $lines, $code);
            $this->assertSame($expected, $code, implode("\n", $lines));

            return implode("\n", $lines);
        };
        $id = $this->page->id();
        $run('--sav');
        $said = $run('');
        $this->assertStringContainsString("$id/old.png: generated (Content Credentials)", $said);
        $this->assertStringContainsString("$id/mine.png: generated (Content Credentials), stays \"none\"", $said);
        $this->assertStringContainsString('Nothing was changed', $said);
        $this->assertStringContainsString('site.png: generated', $said);
        $this->assertStringContainsString('/portrait.png: altered', $said);
        $this->assertStringContainsString('/draft.png: generated', $said);
        $this->assertTrue($this->again('old.png')->aiStatus()->isEmpty());
        $said = $run('--save', 1);
        $this->assertStringContainsString("$id/shut.png: left out.", $said);
        $this->assertStringContainsString('1 pictures were left out', $said);
        chmod($this->page->root() . '/shut.png.txt', 0644);
        $this->assertStringContainsString("$id/shut.png: generated", $run('--save'));
        $this->assertSame('Nobody may write here', $this->again('shut.png')->alt()->value());
        $this->assertSame('generated', $this->again('old.png')->aiStatus()->value());
        $this->assertSame('none', $this->again('mine.png')->aiStatus()->value());
    }
}
