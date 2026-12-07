<?php

declare(strict_types=1);

namespace LMS3\Lms3scormplayer\Tests\Unit\Builder;

use LMS3\Lms3scormplayer\Builder\Appearance;
use LMS3\Lms3scormplayer\Builder\ModuleShell;
use LMS3\Lms3scormplayer\Builder\PackageFolder;
use LMS3\Lms3scormplayer\Tests\Unit\TemporaryDirectoryTrait;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * index.html of a learning module made of pages, and the scripts and styles of its shell
 */
final class ModuleShellTest extends TestCase
{
    use TemporaryDirectoryTrait;

    private ModuleShell $shell;

    protected function setUp(): void
    {
        $this->shell = new ModuleShell();
    }

    /**
     * @return list<array{title: string, html: string, level?: int}>
     */
    private static function pages(): array
    {
        return [
            ['title' => 'Welcome', 'html' => '<h2>Welcome</h2><p>First page</p>'],
            ['title' => 'Fire & <safety>', 'html' => '<p>Second page</p>', 'level' => 2],
            ['title' => '', 'html' => '<p>Third page</p>', 'level' => 7],
        ];
    }

    /**
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    private static function options(array $options = []): array
    {
        return $options + [
            'title' => 'Safety "basics" </script>',
            'language' => 'de',
            'version' => 3,
            'completion' => 'last',
            'labels' => [
                'menu' => 'Menü',
                'menuTitle' => 'Seiten',
                'close' => 'Schließen',
                'previous' => 'Zurück',
                'next' => 'Weiter',
                'fullscreen' => 'Vollbild',
                'page' => 'Seite %d',
                'position' => 'Seite %1$d von %2$d',
                'visited' => 'besucht',
                'current' => 'aktuelle Seite',
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function config(string $html): array
    {
        self::assertSame(1, preg_match('#<script>window\.LMS3_SHELL = (.*?);</script>#', $html, $match));

        return json_decode($match[1], true, 512, JSON_THROW_ON_ERROR);
    }

    #[Test]
    public function everyPageIsASectionOfTheStageAndOnlyTheFirstShows(): void
    {
        $html = $this->shell->html(self::pages(), self::options());

        self::assertSame(3, substr_count($html, '<section class="shell-page"'));
        self::assertStringContainsString('<section class="shell-page" data-page="1" id="shell-page-1" aria-label="Welcome" tabindex="-1">', $html);
        self::assertStringContainsString('data-page="2" id="shell-page-2" aria-label="Fire &amp; &lt;safety&gt;" tabindex="-1" hidden>', $html);
        // the inner HTML of a page is the add-on's, as it is
        self::assertStringContainsString("<h2>Welcome</h2><p>First page</p>\n", $html);
        self::assertMatchesRegularExpression('#<main class="shell-stage">\s*<section#', $html);
        self::assertStringContainsString('<html lang="de">', $html);
    }

    #[Test]
    public function textsAreEscaped(): void
    {
        $html = $this->shell->html(self::pages(), self::options());

        self::assertStringContainsString('<title>Safety &quot;basics&quot; &lt;/script&gt;</title>', $html);
        self::assertStringContainsString('<span class="shell-heading__module">Safety &quot;basics&quot; &lt;/script&gt;</span>', $html);
        self::assertStringContainsString('<span class="shell-menu__text">Fire &amp; &lt;safety&gt;</span>', $html);
        self::assertStringNotContainsString('<safety>', $html);
        // the only end of a script is that of the scripts themselves
        self::assertSame(3, substr_count($html, '</script>'));
        self::assertStringContainsString('aria-label="Menü" title="Menü"', $html);
        self::assertStringContainsString('aria-label="Schließen"', $html);
    }

    #[Test]
    public function aBrokenLanguageBecomesEnglish(): void
    {
        $html = $this->shell->html(self::pages(), self::options(['language' => 'de"><script>']));

        self::assertStringContainsString('<html lang="en">', $html);
    }

    #[Test]
    public function theMenuListsThePagesWithTheirLevels(): void
    {
        $html = $this->shell->html(self::pages(), self::options());

        self::assertStringContainsString('class="shell-menu__item shell-menu__item--level1" data-index="0" aria-current="true">', $html);
        self::assertStringContainsString('class="shell-menu__item shell-menu__item--level2" data-index="1">', $html);
        // a level out of range is the nearest one; a page without a title is called by its number
        self::assertStringContainsString('class="shell-menu__item shell-menu__item--level3" data-index="2"><span class="shell-menu__mark"></span><span class="shell-menu__text">Seite 3</span>', $html);
        self::assertStringContainsString('<span class="shell-sr"> (aktuelle Seite)</span>', $html);
        self::assertStringContainsString('<nav class="shell-menu" id="shell-menu" aria-label="Seiten" hidden>', $html);
        self::assertStringContainsString('<span class="shell-sr">Seite 1 von 3</span>', $html);
        self::assertSame(2, substr_count($html, '<span class="shell-position__short" aria-hidden="true">1 / 3</span>'));
    }

    #[Test]
    public function theConfigurationOfTheScriptHasTheModule(): void
    {
        $html = $this->shell->html(self::pages(), self::options());
        $config = self::config($html);

        self::assertSame('Safety "basics" </script>', $config['title']);
        self::assertSame(3, $config['version']);
        self::assertSame(3, $config['total']);
        self::assertSame('last', $config['completion']);
        self::assertSame([
            ['title' => 'Welcome', 'level' => 1],
            ['title' => 'Fire & <safety>', 'level' => 2],
            ['title' => 'Seite 3', 'level' => 3],
        ], $config['pages']);
        self::assertSame('Seite %1$d von %2$d', $config['labels']['position']);
        // "<", ">" and "&" are written as escapes of JSON
        self::assertStringContainsString('Fire \u0026 \u003Csafety\u003E', $html);
        self::assertStringContainsString("<script src=\"lib/scorm.js\"></script>\n<script src=\"lib/shell.js\"></script>", $html);
    }

    #[Test]
    public function anUnknownCompletionRuleIsAllPagesAndMissingLabelsAreEnglish(): void
    {
        $config = self::config($this->shell->html(self::pages(), self::options(['completion' => 'x', 'version' => 0, 'labels' => ['next' => 'Weiter', 'menu' => '']])));

        self::assertSame('all', $config['completion']);
        self::assertSame(1, $config['version']);
        self::assertSame('Weiter', $config['labels']['next']);
        self::assertSame('Menu', $config['labels']['menu']);
        self::assertSame('Page %d', $config['labels']['page']);
        self::assertSame(ModuleShell::LABELS, array_keys($config['labels']));
    }

    #[Test]
    public function theAccentColourAndWhatStandsOnIt(): void
    {
        $dark = $this->shell->html(self::pages(), self::options(['accentColor' => '#1d4ed8']));
        $light = $this->shell->html(self::pages(), self::options(['accentColor' => '#fde047']));
        $none = $this->shell->html(self::pages(), self::options(['accentColor' => 'red;} body {display:none']));

        self::assertStringContainsString('<style>:root { --shell-accent: #1d4ed8; }</style>', $dark);
        self::assertStringContainsString('<style>:root { --shell-accent: #fde047; --shell-accent-contrast: ' . Appearance::DARK . '; }</style>', $light);
        self::assertStringNotContainsString('--shell-accent', $none);
        self::assertStringNotContainsString('<style>', $this->shell->html(self::pages(), self::options()));
    }

    #[Test]
    public function styleSheetsComeAfterTheOneOfTheShell(): void
    {
        $html = $this->shell->html(self::pages(), self::options([
            'styleSheets' => ['lib/module.css', 'https://example.org/x.css', '../outside.css', 'lib/a"b.css', 'lib/shell.css', 'lib/module.css'],
            'customCss' => true,
            'accentColor' => '#1d4ed8',
        ]));

        preg_match_all('#<link rel="stylesheet" href="([^"]*)">#', $html, $links);
        // only paths in the package, each once
        self::assertSame(['lib/shell.css', 'lib/module.css', 'lib/custom.css'], $links[1]);
        self::assertLessThan(strpos($html, '<style>'), strpos($html, 'lib/custom.css'));

        $plain = $this->shell->html(self::pages(), self::options());
        preg_match_all('#<link rel="stylesheet" href="([^"]*)">#', $plain, $links);
        self::assertSame(['lib/shell.css'], $links[1]);
    }

    #[Test]
    public function scriptsOfTheAddOnComeAfterTheOneOfTheShell(): void
    {
        $html = $this->shell->html(self::pages(), self::options([
            'scripts' => ['lib/quiz.js', 'https://example.org/x.js', '//example.org/x.js', '../outside.js', 'lib/a"b.js',
                'lib/quiz.css', 'lib/shell.js', 'lib/scorm.js', 'lib/quiz.js', ' lib/extra.js ', 42],
        ]));

        preg_match_all('#<script src="([^"]*)"></script>#', $html, $scripts);
        // only paths in the package, each once, the shell's own ones once and first
        self::assertSame(['lib/scorm.js', 'lib/shell.js', 'lib/quiz.js', 'lib/extra.js'], $scripts[1]);
        self::assertStringContainsString("<script src=\"lib/shell.js\"></script>\n<script src=\"lib/quiz.js\"></script>\n<script src=\"lib/extra.js\"></script>\n</body>", $html);
        // the configuration comes before all of them
        self::assertLessThan(strpos($html, 'lib/scorm.js'), strpos($html, 'window.LMS3_SHELL'));

        preg_match_all('#<script src="([^"]*)"></script>#', $this->shell->html(self::pages(), self::options()), $scripts);
        self::assertSame(['lib/scorm.js', 'lib/shell.js'], $scripts[1]);
    }

    #[Test]
    public function theScriptOfTheShellHasTheApiForTheAddOn(): void
    {
        $script = (string)file_get_contents(ModuleShell::ASSETS . '/shell.js');

        foreach (['data:', 'setData:', 'interaction:', 'result:', 'save:', "'ready'"] as $part) {
            self::assertStringContainsString($part, $script);
        }
        // the 4096 characters of SCORM 1.2 and the element names it knows
        self::assertStringContainsString('MAX_STATE = 4096', $script);
        foreach (['student_response', 'correct_responses.0.pattern', 'cmi.core.score.raw', 'cmi.interactions._count', 'latency'] as $element) {
            self::assertStringContainsString($element, $script);
        }
    }

    #[Test]
    public function oneOrNoPage(): void
    {
        $one = $this->shell->html([['title' => 'Only', 'html' => '<p>x</p>']], self::options());
        self::assertSame(2, substr_count($one, 'class="shell-button shell-next" aria-label="Weiter" title="Weiter" disabled>'));

        $none = $this->shell->html([], self::options());
        self::assertSame(0, self::config($none)['total']);
        self::assertStringNotContainsString('<section', $none);
    }

    /**
     * The module of the golden file Fixtures/ModuleShell.html, the index.html the shell wrote before pages had
     * audio and the option width existed
     *
     * @param array<string, mixed> $options
     */
    private function goldenModule(array $pages, array $options = []): string
    {
        return $this->shell->html($pages, self::options($options + [
            'accentColor' => '#1d4ed8',
            'styleSheets' => ['lib/module.css'],
            'scripts' => ['lib/quiz.js'],
            'customCss' => true,
        ]));
    }

    #[Test]
    public function withoutAudioAndWithTheReadingWidthTheIndexIsAsBefore(): void
    {
        $golden = (string)file_get_contents(__DIR__ . '/Fixtures/ModuleShell.html');
        $labels = self::options()['labels'] + ['audio' => 'Ton', 'play' => 'Abspielen', 'pause' => 'Anhalten'];
        // audio that is no file of the package is none
        $broken = self::pages();
        $broken[1]['audio'] = ['src' => '../media/a.mp3', 'type' => 'audio/mpeg', 'label' => 'Ton'];
        $broken[2]['audio'] = 'media/a.mp3';

        self::assertSame($golden, $this->goldenModule(self::pages()));
        self::assertSame($golden, $this->goldenModule(self::pages(), ['width' => 'reading', 'labels' => $labels]));
        self::assertSame($golden, $this->goldenModule(self::pages(), ['width' => 'wide']));
        self::assertSame($golden, $this->goldenModule($broken));
    }

    /**
     * @return list<array{title: string, html: string, level?: int, audio?: mixed}>
     */
    private static function pagesWithAudio(): array
    {
        $pages = self::pages();
        $pages[1]['audio'] = ['src' => 'media/page-2.mp3', 'type' => 'audio/mpeg', 'label' => 'Sprecher "Feuer" & <Rauch>'];
        $pages[2]['audio'] = ['src' => 'media/Page 3.ogg'];

        return $pages;
    }

    #[Test]
    public function aPageWithAudioHasItInThePlayerOfTheLowerBar(): void
    {
        $html = $this->shell->html(self::pagesWithAudio(), self::options());

        // the player in the bar below, between the progress line and the navigation; hidden, named by the label
        // "audio": page 1 has no audio (the script names it by the audio of the page that shows)
        self::assertSame(1, preg_match('#<footer class="shell-bar shell-bar--bottom shell-bar--audio">\s*<div class="shell-progress"[^>]*><span[^>]*></span></div>\s*'
            . '<div class="shell-audio" role="group" aria-label="Audio" hidden>(.*?)</div>\s*<div class="shell-nav">#s', $html, $player));
        // one <audio> for page 2 only (the src of page 3 has a space), nothing loaded before it is played, no autoplay
        self::assertSame(1, substr_count($html, '<audio'));
        self::assertStringContainsString('<audio class="shell-audio__media" data-page="2" data-label="Sprecher &quot;Feuer&quot; &amp; &lt;Rauch&gt;" preload="none">'
            . '<source src="media/page-2.mp3" type="audio/mpeg"></audio>', $player[1]);
        self::assertStringNotContainsString('autoplay', $html);
        self::assertStringNotContainsString('<Rauch>', $html);
        self::assertStringContainsString('class="shell-button shell-audio__toggle" aria-label="Play" title="Play"', $player[1]);
        self::assertStringContainsString('<input type="range" class="shell-audio__seek" min="0" max="0" step="any" value="0" aria-label="Audio" aria-valuetext="0:00" disabled>', $player[1]);
        self::assertSame(3, substr_count($html, '</script>'));
    }

    #[Test]
    public function thePlayerShowsAtOnceWhenTheFirstPageHasAudio(): void
    {
        $pages = self::pages();
        $pages[0]['audio'] = ['src' => 'media/intro.wav', 'type' => 'audio/wav', 'label' => ''];
        $html = $this->shell->html($pages, self::options(['labels' => ['audio' => 'Ton']]));

        // no label: the label "audio"
        self::assertStringContainsString('<div class="shell-audio" role="group" aria-label="Ton">', $html);
        self::assertStringContainsString('<audio class="shell-audio__media" data-page="1" data-label="Ton" preload="none"><source src="media/intro.wav" type="audio/wav"></audio>', $html);
    }

    #[Test]
    public function onlyAudioFilesOfThePackagePlay(): void
    {
        $sources = [
            'media/a.mp3' => 'audio/mpeg',
            ' media/sub/b-1_2.M4A ' => 'audio/mp4',
            'c.ogg' => 'audio/ogg',
            'media/d.opus' => 'audio/ogg',
            'media/e.webm' => 'audio/webm',
            'media/f.flac' => 'audio/flac',
            '../a.mp3' => null,
            'media/../../a.mp3' => null,
            '/media/a.mp3' => null,
            'https://example.org/a.mp3' => null,
            '//example.org/a.mp3' => null,
            'javascript:alert(1)//a.mp3' => null,
            'data:audio/mpeg;base64,AAAA.mp3' => null,
            'media/a"b.mp3' => null,
            'media/a.mp3?x=1' => null,
            'media/a.html' => null,
            'media/a.mp3.php' => null,
            '' => null,
        ];
        foreach ($sources as $src => $type) {
            $html = $this->shell->html([['title' => 'A', 'html' => '<p>a</p>', 'audio' => ['src' => $src]]], self::options());
            if ($type === null) {
                self::assertStringNotContainsString('shell-audio', $html, $src);
            } else {
                self::assertStringContainsString('<source src="' . trim($src) . '" type="' . $type . '">', $html, $src);
            }
        }
        // a type that is no audio type: the one of the extension
        foreach (['text/html', 'audio/mpeg" onerror="x', 'audio/ogg; codecs=opus', 42] as $type) {
            $html = $this->shell->html([['title' => 'A', 'html' => '', 'audio' => ['src' => 'media/a.mp3', 'type' => $type]]], self::options());
            self::assertStringContainsString('<source src="media/a.mp3" type="audio/mpeg">', $html);
        }
        $html = $this->shell->html([['title' => 'A', 'html' => '', 'audio' => ['src' => 'media/a.wav', 'type' => 'Audio/X-WAV']]], self::options());
        self::assertStringContainsString('<source src="media/a.wav" type="audio/x-wav">', $html);
    }

    #[Test]
    public function theLabelsOfThePlayerAreInTheConfigurationOnlyWithAudio(): void
    {
        $config = self::config($this->shell->html(self::pagesWithAudio(), self::options(['labels' => ['play' => 'Abspielen', 'pause' => ' ']])));

        self::assertSame([...ModuleShell::LABELS, ...ModuleShell::AUDIO_LABELS], array_keys($config['labels']));
        self::assertSame('Abspielen', $config['labels']['play']);
        self::assertSame('Pause', $config['labels']['pause']);
        self::assertSame('Audio', $config['labels']['audio']);
        // the pages in the configuration stay as they were
        self::assertSame(['title' => 'Fire & <safety>', 'level' => 2], $config['pages'][1]);

        $plain = self::config($this->shell->html(self::pages(), self::options(['labels' => ['play' => 'Abspielen']])));
        self::assertSame(ModuleShell::LABELS, array_keys($plain['labels']));
    }

    #[Test]
    public function theFullWidthIsAClassOfTheStage(): void
    {
        self::assertStringContainsString('<main class="shell-stage shell-stage--full">', $this->shell->html(self::pages(), self::options(['width' => 'full'])));
        self::assertStringContainsString('<main class="shell-stage">', $this->shell->html(self::pages(), self::options(['width' => 'Full'])));

        $css = (string)file_get_contents(ModuleShell::ASSETS . '/shell.css');
        self::assertStringContainsString('.shell-stage--full .shell-page', $css);
        self::assertStringContainsString('clamp(16px, 4vw, 48px)', $css);
    }

    #[Test]
    public function theScriptOfTheShellPlaysTheAudioOfTheCurrentPage(): void
    {
        $script = (string)file_get_contents(ModuleShell::ASSETS . '/shell.js');

        foreach (['.shell-audio__media', 'showAudio(index)', 'audio.pause()', "labels.pause || 'Pause'", 'data-shell-audio'] as $part) {
            self::assertStringContainsString($part, $script);
        }
        self::assertStringNotContainsString('autoplay', $script);
    }

    #[Test]
    public function theAssetsGoIntoLib(): void
    {
        $this->createTemporaryDirectory();
        try {
            $folder = new PackageFolder($this->directory . '/package');
            $this->shell->addAssets($folder);

            self::assertSame(['lib/shell.css', 'lib/shell.js'], $folder->files());
            self::assertStringContainsString('lms3module|v=', (string)file_get_contents($folder->path('lib/shell.js')));
        } finally {
            $this->removeTemporaryDirectory();
        }
    }
}
