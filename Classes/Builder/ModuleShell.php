<?php

declare(strict_types=1);

namespace LMS3\Lms3scormplayer\Builder;

/**
 * The frame of a learning module made of pages, as the Creator builds it: index.html with a bar on top (menu,
 * title of the module and of the page, fullscreen in the middle, back/position/forward on the right), the
 * pages on a stage that scrolls, a bar below (progress line, back/position/forward) and the menu with all
 * pages. lib/shell.js shows one page at a time and reports the pages seen to the LMS through lib/scorm.js,
 * the adapter of ScormPackageWriter::addAdapter(), which the caller adds. A page may have an audio file, played
 * in the middle of the bar below while the page shows; the option width "full" lets the pages use the whole
 * width of the stage. Without both the index.html is the same as before they existed.
 *
 * The state the script saves (cmi.suspend_data) is "lms3module|v=3|n=12|s=fff|c=1|p=12", with r (score), g
 * (passed/failed) and data of the add-on once its scripts report them, read by
 * Service\Progress\Decoder\ModuleDecoder. Scripts of the add-on (option scripts) use window.LMS3Shell.
 *
 * @author (c) 2026 Stefan Ramaker <sramaker@learntube.de>
 */
class ModuleShell
{
    public const ASSETS = __DIR__ . '/../../Resources/Private/Builder/Shell';

    /** the labels of the shell, in the language of the module */
    public const LABELS = ['menu', 'menuTitle', 'close', 'previous', 'next', 'fullscreen', 'page', 'position', 'visited', 'current'];

    /** the labels of the audio player, in the configuration only when a page has audio */
    public const AUDIO_LABELS = ['audio', 'play', 'pause'];

    /** the types of audio files by their extension, for an audio without a type */
    public const AUDIO_TYPES = [
        'mp3' => 'audio/mpeg',
        'm4a' => 'audio/mp4',
        'mp4' => 'audio/mp4',
        'aac' => 'audio/aac',
        'oga' => 'audio/ogg',
        'ogg' => 'audio/ogg',
        'opus' => 'audio/ogg',
        'wav' => 'audio/wav',
        'weba' => 'audio/webm',
        'webm' => 'audio/webm',
        'flac' => 'audio/flac',
    ];

    /**
     * lib/shell.js and lib/shell.css
     *
     * @throws BuildException
     */
    public function addAssets(PackageFolder $folder): void
    {
        $folder->copy(self::ASSETS . '/shell.js', 'lib/shell.js');
        $folder->copy(self::ASSETS . '/shell.css', 'lib/shell.css');
    }

    /**
     * The whole index.html of the module
     *
     * @param list<array{title: string, html: string, level?: int, audio?: array{src: string, type?: string, label?: string}}> $pages
     *        html: the inner HTML of the page, already safe (the add-on cleans what editors typed)
     *        audio: a file in the package (e.g. media/page-2.mp3) played in the bar below while the page shows;
     *        type: its MIME type (else by the extension), label: what it is (else the label "audio")
     * @param array{title: string, language: string, version: int, completion: string, labels: array<string, string>,
     *        accentColor?: string, styleSheets?: list<string>, scripts?: list<string>, customCss?: bool,
     *        width?: string} $options
     *        version: content version (pages seen count only for the same version)
     *        completion: "all" pages seen, or the "last" page reached
     *        styleSheets: further style sheets of the add-on in the package, e.g. ['lib/module.css'], after shell.css
     *        scripts: scripts of the add-on in the package, e.g. ['lib/quiz.js'], loaded after lib/shell.js: they
     *        find window.LMS3Shell ready, with the restored state
     *        customCss: the package has lib/custom.css, the style sheet of the installation, linked after all others
     *        width: "reading" (default) a column for reading, "full" the whole width of the stage less side margins
     */
    public function html(array $pages, array $options): string
    {
        $h = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES | ENT_HTML5 | ENT_SUBSTITUTE, 'UTF-8');
        $labels = $this->labels((array)($options['labels'] ?? []));
        $l = static fn(string $key): string => $h($labels[$key]);
        $title = trim((string)($options['title'] ?? ''));
        $pages = array_values($pages);
        $total = count($pages);
        $titles = [];
        $levels = [];
        $audios = [];
        foreach ($pages as $index => $page) {
            $pageTitle = trim((string)($page['title'] ?? ''));
            $titles[] = $pageTitle !== '' ? $pageTitle : str_replace('%d', (string)($index + 1), $labels['page']);
            $levels[] = max(1, min(3, (int)($page['level'] ?? 1)));
            $audio = self::audio($page['audio'] ?? null);
            if ($audio !== null) {
                $audios[$index] = $audio;
            }
        }
        // the player and its labels only when a page has audio: other modules stay as they were
        if ($audios !== []) {
            $labels += $this->audioLabels((array)($options['labels'] ?? []));
        }

        $sections = '';
        $menu = '';
        foreach ($pages as $index => $page) {
            $number = $index + 1;
            // one page shows at a time; lib/shell.js shows the one the learner is on
            $sections .= sprintf(
                "    <section class=\"shell-page\" data-page=\"%d\" id=\"shell-page-%d\" aria-label=\"%s\" tabindex=\"-1\"%s>\n%s\n    </section>\n",
                $number,
                $number,
                $h($titles[$index]),
                $index === 0 ? '' : ' hidden',
                (string)($page['html'] ?? '')
            );
            $menu .= sprintf(
                "      <li><button type=\"button\" class=\"shell-menu__item shell-menu__item--level%d\" data-index=\"%d\"%s>"
                    . "<span class=\"shell-menu__mark\"></span><span class=\"shell-menu__text\">%s</span><span class=\"shell-sr\">%s</span></button></li>\n",
                $levels[$index],
                $index,
                $index === 0 ? ' aria-current="true"' : '',
                $h($titles[$index]),
                $index === 0 ? $h(' (' . $labels['current'] . ')') : ''
            );
        }

        $config = [
            'title' => $title,
            'version' => max(1, (int)($options['version'] ?? 1)),
            'total' => $total,
            'completion' => ($options['completion'] ?? '') === 'last' ? 'last' : 'all',
            'pages' => array_map(
                static fn(string $pageTitle, int $level): array => ['title' => $pageTitle, 'level' => $level],
                $titles,
                $levels
            ),
            'labels' => $labels,
        ];
        $json = (string)json_encode(
            $config,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE
        );

        $scripts = '';
        foreach ($this->scripts($options) as $script) {
            $scripts .= "\n<script src=\"" . $h($script) . '"></script>';
        }
        $styles = '';
        foreach ($this->styleSheets($options) as $styleSheet) {
            $styles .= "\n  <link rel=\"stylesheet\" href=\"" . $h($styleSheet) . '">';
        }
        $accentColor = Appearance::color($options['accentColor'] ?? '');
        if ($accentColor !== '') {
            $contrast = Appearance::contrastColor($accentColor);
            $styles .= "\n  <style>:root { --shell-accent: " . $accentColor . ';'
                . ($contrast !== '' ? ' --shell-accent-contrast: ' . $contrast . ';' : '') . ' }</style>';
        }
        $language = preg_match('/^[A-Za-z]{2,3}(-[A-Za-z0-9]{1,8})*$/', (string)($options['language'] ?? '')) === 1
            ? (string)$options['language']
            : 'en';
        $position = $total > 0 ? '1 / ' . $total : '';
        $positionLabel = $total > 0 ? $h(self::position($labels['position'], 1, $total)) : '';
        $firstTitle = $h($titles[0] ?? '');
        $progress = $total > 0 ? round(100 / $total, 4) : 0;
        $stageClass = ($options['width'] ?? '') === 'full' ? 'shell-stage shell-stage--full' : 'shell-stage';
        $icon = static fn(string $path): string => '<svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" '
            . 'stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $path . '</svg>';
        $icons = [
            'menu' => $icon('<path d="M4 6h16M4 12h16M4 18h16"/>'),
            'close' => $icon('<path d="M6 6l12 12M18 6L6 18"/>'),
            'fullscreen' => $icon('<path d="M4 9V4h5M20 9V4h-5M4 15v5h5M20 15v5h-5"/>'),
            'previous' => $icon('<path d="M15 5l-7 7 7 7"/>'),
            'next' => $icon('<path d="M9 5l7 7-7 7"/>'),
        ];
        $footerClass = 'shell-bar shell-bar--bottom';
        $player = '';
        if ($audios !== []) {
            $footerClass .= ' shell-bar--audio';
            $player = $this->player($audios, $labels, $h, $icon) . "\n";
        }
        // back, position, forward: on the right of both bars; the position of the upper one is read out
        $navigation = static function (bool $live) use ($l, $h, $icons, $position, $positionLabel, $total): string {
            return sprintf(
                "    <div class=\"shell-nav\">\n"
                    . "      <button type=\"button\" class=\"shell-button shell-previous\" aria-label=\"%1\$s\" title=\"%1\$s\" disabled>%2\$s</button>\n"
                    . "      <p class=\"shell-position\"%3\$s><span class=\"shell-position__short\" aria-hidden=\"true\">%5\$s</span><span class=\"shell-sr\">%4\$s</span></p>\n"
                    . "      <button type=\"button\" class=\"shell-button shell-next\" aria-label=\"%6\$s\" title=\"%6\$s\"%7\$s>%8\$s</button>\n"
                    . '    </div>',
                $l('previous'),
                $icons['previous'],
                $live ? ' aria-live="polite"' : '',
                $positionLabel,
                $h($position),
                $l('next'),
                $total > 1 ? '' : ' disabled',
                $icons['next']
            );
        };

        return <<<HTML
            <!doctype html>
            <html lang="{$h($language)}">
            <head>
              <meta charset="utf-8">
              <meta name="viewport" content="width=device-width, initial-scale=1">
              <title>{$h($title)}</title>
              <link rel="stylesheet" href="lib/shell.css">{$styles}
            </head>
            <body>
            <div class="shell-app">
              <header class="shell-bar shell-bar--top">
                <div class="shell-bar__start">
                  <button type="button" class="shell-button shell-menu-open" aria-label="{$l('menu')}" title="{$l('menu')}" aria-expanded="false" aria-controls="shell-menu">{$icons['menu']}</button>
                  <p class="shell-heading"><span class="shell-heading__module">{$h($title)}</span><span class="shell-heading__page">{$firstTitle}</span></p>
                </div>
                <div class="shell-bar__center">
                  <button type="button" class="shell-button shell-fullscreen" aria-label="{$l('fullscreen')}" title="{$l('fullscreen')}">{$icons['fullscreen']}</button>
                </div>
            {$navigation(true)}
              </header>
              <main class="{$stageClass}">
            {$sections}  </main>
              <footer class="{$footerClass}">
                <div class="shell-progress" aria-hidden="true"><span style="width: {$progress}%"></span></div>
            {$player}{$navigation(false)}
              </footer>
              <div class="shell-backdrop" hidden></div>
              <nav class="shell-menu" id="shell-menu" aria-label="{$l('menuTitle')}" hidden>
                <div class="shell-menu__head">
                  <p class="shell-menu__title">{$l('menuTitle')}</p>
                  <button type="button" class="shell-button shell-menu-close" aria-label="{$l('close')}" title="{$l('close')}">{$icons['close']}</button>
                </div>
                <ol class="shell-menu__list">
            {$menu}    </ol>
              </nav>
            </div>
            <script>window.LMS3_SHELL = {$json};</script>
            <script src="lib/scorm.js"></script>
            <script src="lib/shell.js"></script>{$scripts}
            </body>
            </html>

            HTML;
    }

    /**
     * The audio player in the middle of the bar below: one <audio> per page with audio (preload none, nothing is
     * loaded before the learner plays it), play/pause, a slider for the position and the time. It shows the
     * audio of the page the learner is on; lib/shell.js switches it with the page and hides it on pages without.
     *
     * @param non-empty-array<int, array{src: string, type: string, label: string}> $audios by the index of the page
     * @param array<string, string> $labels
     * @param \Closure(string): string $h
     * @param \Closure(string): string $icon
     */
    private function player(array $audios, array $labels, \Closure $h, \Closure $icon): string
    {
        $media = '';
        foreach ($audios as $index => $audio) {
            $media .= sprintf(
                "      <audio class=\"shell-audio__media\" data-page=\"%d\" data-label=\"%s\" preload=\"none\"><source src=\"%s\" type=\"%s\"></audio>\n",
                $index + 1,
                $h($audio['label'] !== '' ? $audio['label'] : $labels['audio']),
                $h($audio['src']),
                $h($audio['type'])
            );
        }
        $first = $audios[0] ?? null;
        $play = '<span class="shell-audio__play">' . str_replace(' fill="none"', ' fill="currentColor"', $icon('<path d="M8 5.5v13l10.5-6.5z"/>')) . '</span>';
        $pause = '<span class="shell-audio__pause">' . str_replace(' fill="none"', ' fill="currentColor"', $icon('<path d="M8 6h2v12H8zM14 6h2v12h-2z"/>')) . '</span>';

        return sprintf(
            "    <div class=\"shell-audio\" role=\"group\" aria-label=\"%1\$s\"%2\$s>\n%3\$s"
                . "      <button type=\"button\" class=\"shell-button shell-audio__toggle\" aria-label=\"%4\$s\" title=\"%4\$s\">%5\$s%6\$s</button>\n"
                . "      <input type=\"range\" class=\"shell-audio__seek\" min=\"0\" max=\"0\" step=\"any\" value=\"0\" aria-label=\"%7\$s\" aria-valuetext=\"0:00\" disabled>\n"
                . "      <span class=\"shell-audio__time\" aria-hidden=\"true\">0:00</span>\n"
                . '    </div>',
            $h($first !== null && $first['label'] !== '' ? $first['label'] : $labels['audio']),
            $first !== null ? '' : ' hidden',
            $media,
            $h($labels['play']),
            $play,
            $pause,
            $h($labels['audio'])
        );
    }

    /**
     * The audio of a page: a relative path in the package with the extension of an audio file, else none
     *
     * @return array{src: string, type: string, label: string}|null
     */
    private static function audio(mixed $audio): ?array
    {
        if (!is_array($audio) || !is_string($audio['src'] ?? null)) {
            return null;
        }
        $src = trim($audio['src']);
        $extensions = implode('|', array_keys(self::AUDIO_TYPES));
        if (
            preg_match('#^[A-Za-z0-9_][A-Za-z0-9_./-]*\.(' . $extensions . ')$#i', $src, $match) !== 1
            || in_array('..', explode('/', $src), true)
        ) {
            return null;
        }
        $type = is_string($audio['type'] ?? null) ? strtolower(trim($audio['type'])) : '';
        if (preg_match('#^audio/[a-z0-9][a-z0-9.+-]*$#', $type) !== 1) {
            $type = self::AUDIO_TYPES[strtolower($match[1])];
        }
        $label = is_string($audio['label'] ?? null) ? trim($audio['label']) : '';

        return ['src' => $src, 'type' => $type, 'label' => $label];
    }

    /**
     * "Page %1$d of %2$d" with the numbers
     */
    public static function position(string $label, int $page, int $total): string
    {
        return str_replace(['%1$d', '%2$d'], [(string)$page, (string)$total], $label);
    }

    /**
     * The labels of the add-on, English ones for those it left out
     *
     * @param array<mixed> $labels
     * @return array<string, string>
     */
    private function labels(array $labels): array
    {
        $defaults = [
            'menu' => 'Menu',
            'menuTitle' => 'Pages',
            'close' => 'Close',
            'previous' => 'Previous page',
            'next' => 'Next page',
            'fullscreen' => 'Fullscreen',
            'page' => 'Page %d',
            'position' => 'Page %1$d of %2$d',
            'visited' => 'visited',
            'current' => 'current page',
        ];
        $result = [];
        foreach ($defaults as $key => $default) {
            $value = $labels[$key] ?? null;
            $result[$key] = is_string($value) && trim($value) !== '' ? $value : $default;
        }

        return $result;
    }

    /**
     * The labels of the audio player, English ones for those the add-on left out
     *
     * @param array<mixed> $labels
     * @return array<string, string>
     */
    private function audioLabels(array $labels): array
    {
        $result = [];
        foreach (array_combine(self::AUDIO_LABELS, ['Audio', 'Play', 'Pause']) as $key => $default) {
            $value = $labels[$key] ?? null;
            $result[$key] = is_string($value) && trim($value) !== '' ? $value : $default;
        }

        return $result;
    }

    /**
     * lib/shell.css, the style sheets of the add-on, lib/custom.css: paths in the package only
     *
     * @param array<string, mixed> $options
     * @return list<string>
     */
    private function styleSheets(array $options): array
    {
        $styleSheets = ['lib/shell.css', ...self::paths($options['styleSheets'] ?? [], 'css')];
        if (($options['customCss'] ?? false) === true) {
            $styleSheets[] = 'lib/custom.css';
        }

        // lib/shell.css is in the head already
        return array_values(array_slice(array_unique($styleSheets), 1));
    }

    /**
     * The scripts of the add-on after lib/scorm.js and lib/shell.js: paths in the package only
     *
     * @param array<string, mixed> $options
     * @return list<string>
     */
    private function scripts(array $options): array
    {
        return array_values(array_diff(
            array_unique(self::paths($options['scripts'] ?? [], 'js')),
            ['lib/scorm.js', 'lib/shell.js']
        ));
    }

    /**
     * Relative paths in the package with the extension, others left out
     *
     * @return list<string>
     */
    private static function paths(mixed $paths, string $extension): array
    {
        $result = [];
        foreach ((array)$paths as $path) {
            $path = is_string($path) ? trim($path) : '';
            if (
                preg_match('#^[A-Za-z0-9_][A-Za-z0-9_./-]*\.' . $extension . '$#', $path) === 1
                && !in_array('..', explode('/', $path), true)
            ) {
                $result[] = $path;
            }
        }

        return $result;
    }
}
