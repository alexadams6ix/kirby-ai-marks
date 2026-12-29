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
        $blueprint = ['files/default' => ['fields' => ['aistatus' => 'fields/ai-status']]];
        self::$kirby = new App(['roots' => ['index' => self::$site], 'blueprints' => $blueprint]);
        self::$kirby->impersonate('kirby');
    }

    protected function setUp(): void
    {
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

    private function add(string $bytes, string $name = 'fox.png', array $content = []): File
    {
        return $this->page->createFile(['source' => self::upload($bytes, $name), 'filename' => $name, 'content' => $content]);
    }

    /** The file as the next request sees it. */
    private function again(string $name = 'fox.png'): File
    {
        self::$kirby = self::$kirby->clone();
        self::$kirby->impersonate('kirby');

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

    public function testThumbsLoseTheMark(): void
    {
        $file = $this->add(self::drawn('trainedAlgorithmicMedia'));
        $thumb = $file->resize(20)->save();
        $this->assertFileExists($thumb->root());
        $this->assertNull(\Imagera\AiMarks\AiMark::read($thumb->root()));
    }

    public function testTheFieldBlueprint(): void
    {
        $this->assertSame('select', \Kirby\Cms\Blueprint::find('fields/ai-status')['type'] ?? null);
        $file = $this->add(self::drawn('trainedAlgorithmicMedia'));
        $form = new \Kirby\Form\Form(['fields' => $file->blueprint()->fields(), 'model' => $file, 'values' => []]);
        $props = $form->fields()->first()->toArray();
        $this->assertSame('select', $props['type']);
        $this->assertSame('AI in this picture', $props['label']);
        $this->assertSame(['generated', 'altered', 'none'], array_column($props['options'], 'value'));
        $this->assertSame(['Made with AI', 'Changed with AI', 'No AI'], array_column($props['options'], 'text'));
    }

    public function testTheCommandReadsWhatIsThereAlready(): void
    {
        // Copied by hand, so no hook has seen them.
        file_put_contents($this->page->root() . '/old.png', self::drawn('trainedAlgorithmicMedia'));
        file_put_contents($this->page->root() . '/mine.png', self::drawn('trainedAlgorithmicMedia'));
        file_put_contents($this->page->root() . '/mine.png.txt', 'Aistatus: none');
        $run = function (string $options): string {
            exec('cd ' . escapeshellarg(self::$site) . " && vendor/bin/kirby ai-marks:scan $options 2>&1", $lines, $code);
            $this->assertSame(0, $code, implode("\n", $lines));

            return implode("\n", $lines);
        };
        $id = $this->page->id();
        $said = $run('--dry-run');
        $this->assertStringContainsString("$id/old.png: generated (Content Credentials)", $said);
        $this->assertStringContainsString("$id/mine.png: generated (Content Credentials), stays \"none\"", $said);
        $this->assertStringContainsString('nothing was changed', $said);
        $this->assertTrue($this->again('old.png')->aiStatus()->isEmpty());
        $run('');
        $this->assertSame('generated', $this->again('old.png')->aiStatus()->value());
        $this->assertSame('none', $this->again('mine.png')->aiStatus()->value());
    }
}
