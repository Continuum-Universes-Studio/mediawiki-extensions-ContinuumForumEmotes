<?php
namespace ContinuumUniverses\ForumEmotes;

use OutputPage;
use DOMDocument, DOMXPath;
use MediaWiki\MediaWikiServices;
use MediaWiki\Title\Title;
use MediaWiki\Parser\Parser;
use SkinTemplate;
use QuickTemplate;
use File;
use Skin;
use MediaWiki\ResourceLoader\Context as ResourceLoaderContext;
use MediaWiki\Config\Config;
use MediaWiki\Html\Html;

class Hooks {
    // Tune this to your “emoji” size in CSS pixels at 1x
    public static function onParserFirstCallInit( Parser $parser )
    {
        // Register <emote /> tag for legacy parser (non-Parsoid rendering paths)
        $parser->setHook('emote', [self::class, 'renderEmoteTag']);
    }


    /**
     * Render <emote name="foo"/> to HTML for legacy parser outputs
     */
    public static function renderEmoteTag( $input, array $args, Parser $parser, $frame )
    {
        $name = $args['name'] ?? '';
        $map = self::getEmoteMap();
        $src = $map[$name] ?? '';
        if ($src === '') {
            return ''; // unknown token: render nothing (or fallback text)
        }
        $alt = ':' . htmlspecialchars($name) . ':';
        $html = '<span class="fe-emote" typeof="mw:Extension/emote" data-mw=' .
            htmlspecialchars(json_encode(['attrs' => ['name' => $name]])) .
            '><img class="fe-emote-img" src="' . htmlspecialchars($src) . '" alt="' . $alt . '"/></span>';
        return $html;
    }


    public static function onBeforePageDisplay(OutputPage $out, Skin $skin): void
    {
        // Pass the token->src map to client for VE and previews
        $map = self::getEmoteMap();

        $out->addModules(['ext.forumemotes.core']);
    }


    private static function getEmoteMap(): array
    {
        try {
            $title = Title::newFromText('MediaWiki:ForumEmotes.json');
            if (!$title || !$title->exists()) return [];
            $services = \MediaWiki\MediaWikiServices::getInstance();
            $page = $services->getWikiPageFactory()->newFromTitle($title);
            $rev = $page->getRevisionRecord();
            if (!$rev) return [];
            $content = $rev->getContent(\MediaWiki\Revision\SlotRecord::MAIN);
            if ($content && method_exists($content, 'getNativeData')) {
                $data = $content->getNativeData();
            } else {
                $data = json_decode( method_exists( $content, 'serialize' ) ? $content->serialize() : '', true ) ?: [];
            }
            return is_array($data) ? $data : [];
        } catch (\Throwable $e) {
            // Do NOT blow up RL; just return empty and log if you want.
            return [];
        }
    }

    private const BASE_EMOTE_PX = 24; // 24px renders nicely at 1.1em on normal UIs
    // Compatible with MW 1.39+ (skin name string or Skin object) and older
    public static function onResourceLoaderGetConfigVars(array &$vars, $skin = null, Config $config = null): void
    {
        // Never throw from RL; just provide an array (can be empty)
        $vars['wgForumEmoteSources'] = self::getEmoteMap();
    }
    public static function onSkinSubPageSubtitle(string &$subpages, Skin $skin, OutputPage $out): void
    {
        $map = ContinuumEmoteStore::load();
        if (!$map || !is_array($map)) {
            return;
        }

        $services = MediaWikiServices::getInstance();
        $repo     = $services->getRepoGroup();

        // Rebuild sources (same function that main code uses)
        $sourcesByToken = self::buildSourcesMap($map, $repo);

        foreach ($sourcesByToken as $token => $src) {
            // Basic safe HTML replacing, no regex needed for breadcrumbs
            $emojiHtml = self::emojiHtml($token, $src);
            $subpages = str_replace($token, $emojiHtml, $subpages);
        }
    }

    /**
     * Generate plain emoji HTML (same output tags as in page content)
     */
    private static function emojiHtml(string $alt, array $src): string
    {
        $style = 'vertical-align:-0.2em;width:1.1em;height:1.1em';

        if ($src['kind'] === 'svg' && !empty($src['svg'])) {
            $x1 = htmlspecialchars($src['x1']);
            return "<img class=\"mw-emote\" alt=\"{$alt}\" src=\"{$x1}\" style=\"{$style}\" loading=\"lazy\" decoding=\"async\">";
        }

        $x1 = htmlspecialchars($src['x1']);
        return "<img class=\"mw-emote\" alt=\"{$alt}\" src=\"{$x1}\" style=\"{$style}\" loading=\"lazy\" decoding=\"async\">";
    }


    public static function onOutputPageBeforeHTML( OutputPage $out, &$text ): bool {
        $map = ContinuumEmoteStore::load();
        if ( !$map || !is_array( $map ) ) return true;

        $services = MediaWikiServices::getInstance();
        $repo     = $services->getRepoGroup();

        // Build sources per token (mime + urls for 1x/2x/3x and/or svg)
        $sourcesByToken = self::buildSourcesMap( $map, $repo );

        // ---- UTF-8 SAFE DOM LOAD ----
        $doc = new DOMDocument('1.0', 'UTF-8');
        $prev = libxml_use_internal_errors( true );
        $doc->loadHTML(
            '<?xml encoding="UTF-8">' . $text,
            LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NOERROR | LIBXML_NOWARNING
        );
        libxml_clear_errors();
        libxml_use_internal_errors( $prev );

        $xp = new DOMXPath( $doc );
        $nodes = $xp->query(
            '//text()[not(ancestor::code or ancestor::pre or ancestor::textarea or ancestor::script or ancestor::style)]'
        );

        $tokens = array_keys( $sourcesByToken );
        if ( !$tokens ) { $text = $doc->saveHTML(); return true; }
        $alts = array_map( static fn($t)=>preg_quote($t,'~'), $tokens );
        $pattern = '~(?<![\pL\pN_])(' . implode('|', $alts) . ')(?![\pL\pN_])~u';

        foreach ( $nodes as $node ) {
            $orig = $node->nodeValue;
            if ( $orig === '' ) continue;

            $parts = preg_split( $pattern, $orig, -1, PREG_SPLIT_DELIM_CAPTURE );
            if ( $parts === null || count($parts) === 1 ) continue;

            $frag = $doc->createDocumentFragment();

            foreach ( $parts as $i => $part ) {
                if ( $i % 2 === 1 ) {
                    $src = $sourcesByToken[$part] ?? null;
                    if ( $src ) {
                        // Create responsive element
                        $frag->appendChild( self::createResponsiveEmoteNode( $doc, $part, $src ) );
                        continue;
                    }
                }
                $frag->appendChild( $doc->createTextNode( $part ) );
            }

            $node->parentNode->replaceChild( $frag, $node );
        }

        $emoteNodes = $xp->query( '//emote[@name]' );
        if ( $emoteNodes ) {
            foreach ( $emoteNodes as $emoteNode ) {
                if ( !( $emoteNode instanceof \DOMElement ) ) {
                    continue;
                }

                $token = $emoteNode->getAttribute( 'name' );
                $src = $sourcesByToken[$token] ?? null;
                if ( !$src ) {
                    continue;
                }

                $emoteNode->parentNode->replaceChild(
                    self::createResponsiveEmoteNode( $doc, $token, $src ),
                    $emoteNode
                );
            }
        }

        $text = $doc->saveHTML();
        return true;
    }

    /** Build per-token sources with mime + 1x/2x/3x and/or svg */
    private static function buildSourcesMap( array $map, $repo ): array {
        $out = [];
        $titleMem = [];

        foreach ( $map as $token => $target ) {
            // Raw http(s): we can’t transform; just supply as 1x
            if ( is_string($target) && preg_match('~^https?://~i', $target) ) {
                $out[$token] = [
                    'kind' => 'raster-external',
                    'x1'   => $target,
                    // no x2/x3 because we can’t generate thumbs for remote files
                ];
                continue;
            }

            if ( is_string($target) && preg_match('/^File:/i', $target) ) {
                $title = $titleMem[$target] ?? Title::newFromText($target, NS_FILE);
                $titleMem[$target] = $title;

                if ( $title ) {
                    /** @var File|null $file */
                    $file = $repo->findFile( $title );
                    if ( $file ) {
                        $out[$token] = self::sourcesForFile( $file );
                        continue;
                    }
                }
            }

            // Fallback: literal path as 1x
            $out[$token] = [ 'kind' => 'raster-external', 'x1' => (string)$target ];
        }

        return $out;
    }

    /** Decide the best responsive sources for a MediaWiki File */
    private static function sourcesForFile( File $file ): array {
        $mime = method_exists($file,'getMimeType') ? ( $file->getMimeType() ?? '' ) : '';
        $animated = in_array( $mime, [ 'image/gif', 'image/webp' ], true );

        if ( $animated ) {
            // Keep original to preserve animation
            return [ 'kind' => 'animated', 'x1' => $file->getUrl() ];
        }

        if ( $mime === 'image/svg+xml' ) {
            // Serve vector first for infinite crispness,
            // with PNG thumbnail fallbacks (1x/2x/3x) for strict servers or odd CSPs.
            $x1 = self::thumbUrl( $file, self::BASE_EMOTE_PX );
            $x2 = self::thumbUrl( $file, self::BASE_EMOTE_PX * 2 );
            $x3 = self::thumbUrl( $file, self::BASE_EMOTE_PX * 3 );
            return [
                'kind' => 'svg',
                'svg'  => $file->getUrl(),
                'x1'   => $x1 ?? $file->getUrl(),
                'x2'   => $x2 ?? null,
                'x3'   => $x3 ?? null,
            ];
        }

        // Raster stills: provide 1x/2x/3x
        $x1 = self::thumbUrl( $file, self::BASE_EMOTE_PX );
        $x2 = self::thumbUrl( $file, self::BASE_EMOTE_PX * 2 );
        $x3 = self::thumbUrl( $file, self::BASE_EMOTE_PX * 3 );

        // Fallbacks if thumb fails (rare)
        $fallback = $file->getUrl();
        return [
            'kind' => 'raster',
            'x1'   => $x1 ?? $fallback,
            'x2'   => $x2 ?? null,
            'x3'   => $x3 ?? null,
        ];
    }

    private static function thumbUrl( File $file, int $width ): ?string {
        $thumb = $file->transform( [ 'width' => $width ] );
        if ( $thumb && method_exists($thumb,'isError') && !$thumb->isError() ) {
            return $thumb->getUrl();
        }
        return null;
    }

    /** Build either <picture> (for SVG) or <img> (for rasters) with srcset */
    private static function createResponsiveEmoteNode( DOMDocument $doc, string $alt, array $src ) {
        $style = 'vertical-align:-0.2em;width:1.1em;height:1.1em';

        if ( $src['kind'] === 'svg' && !empty($src['svg']) ) {
            // <picture><source type="image/svg+xml" srcset="..."><img ... srcset="..."></picture>
            $picture = $doc->createElement('picture');

            $source = $doc->createElement('source');
            $source->setAttribute('type','image/svg+xml');
            $source->setAttribute('srcset', $src['svg']);
            $picture->appendChild($source);

            $img = $doc->createElement('img');
            $img->setAttribute('class','mw-emote');
            $img->setAttribute('alt',$alt);
            $img->setAttribute('loading','lazy');
            $img->setAttribute('decoding','async');
            $img->setAttribute('style',$style);

            // Fallback src + density-aware srcset
            $img->setAttribute('src', $src['x1']);
            $srcset = [ $src['x1'] . ' 1x' ];
            if ( !empty($src['x2']) ) $srcset[] = $src['x2'] . ' 2x';
            if ( !empty($src['x3']) ) $srcset[] = $src['x3'] . ' 3x';
            $img->setAttribute('srcset', implode(', ', $srcset) );

            $picture->appendChild($img);
            return $picture;
        }

        // Animated or raster: plain <img> with density srcset
        $img = $doc->createElement('img');
        $img->setAttribute('class','mw-emote');
        $img->setAttribute('alt',$alt);
        $img->setAttribute('loading','lazy');
        $img->setAttribute('decoding','async');
        $img->setAttribute('style',$style);

        $img->setAttribute('src', $src['x1']);
        $srcset = [ $src['x1'] . ' 1x' ];
        if ( !empty($src['x2']) ) $srcset[] = $src['x2'] . ' 2x';
        if ( !empty($src['x3']) ) $srcset[] = $src['x3'] . ' 3x';
        $img->setAttribute('srcset', implode(', ', $srcset) );

        return $img;
    }

    public static function onSkinTemplateOutputPageBeforeExec(SkinTemplate $skin, QuickTemplate $tpl): void
    {
        $process = function ($html) {
            if ($html === '' || $html === null) return $html;
            // Reuse the DOM replacement helper on each HTML fragment.
            return self::replaceTokensInHtml( (string)$html );
        };

        // Common places breadcrumbs/subtitles live across skins
        $tpl->set('subtitle', $process($tpl->get('subtitle')));
        $tpl->set('headelement', $process($tpl->get('headelement')));

        // If your skin exposes a breadcrumb variable, process it too
        if (method_exists($tpl, 'get')) {
            foreach (['dataAfterContent', 'dataBeforeContent', 'dataNavigation'] as $k) {
                if ($tpl->get($k)) $tpl->set($k, $process($tpl->get($k)));
            }
        }
    }
    public static function replaceTokensInHtml(string $html): string
    {
        $map = ContinuumEmoteStore::load();
        if ( !$map || !is_array( $map ) ) {
            return $html;
        }

        $services = MediaWikiServices::getInstance();
        $repo     = $services->getRepoGroup();
        $sourcesByToken = self::buildSourcesMap( $map, $repo );

        return self::replaceTokensInHtmlWithMap( $html, $sourcesByToken );
    }

    public static function replaceTokensInHtmlPreserveText( string $html ): string {
        $map = ContinuumEmoteStore::load();
        if ( !$map || !is_array( $map ) ) {
            return $html;
        }

        $services = MediaWikiServices::getInstance();
        $repo = $services->getRepoGroup();
        $sourcesByToken = self::buildSourcesMap( $map, $repo );

        return self::replaceTokensInHtmlPreserveTextWithMap( $html, $sourcesByToken );
    }

    private static function replaceTokensInHtmlWithMap( string $html, array $sourcesByToken ): string
    {
        $doc = new DOMDocument('1.0', 'UTF-8');
        $prev = libxml_use_internal_errors(true);
        $doc->loadHTML(
            '<?xml encoding="UTF-8">' . $html,
            LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NOERROR | LIBXML_NOWARNING
        );
        libxml_clear_errors();
        libxml_use_internal_errors($prev);

        $xp = new DOMXPath($doc);
        $nodes = $xp->query('//text()[not(ancestor::code|ancestor::pre|ancestor::textarea|ancestor::script|ancestor::style)]');

        $tokens = array_keys($sourcesByToken);
        if (!$tokens) return $html;
        $alts = array_map(static fn($t) => preg_quote($t, '~'), $tokens);
        $pattern = '~(?<![\pL\pN_])(' . implode('|', $alts) . ')(?![\pL\pN_])~u';

        foreach ($nodes as $node) {
            $orig = $node->nodeValue;
            if ($orig === '') continue;
            $parts = preg_split($pattern, $orig, -1, PREG_SPLIT_DELIM_CAPTURE);
            if ($parts === null || count($parts) === 1) continue;
            $frag = $doc->createDocumentFragment();
            foreach ($parts as $i => $part) {
                if ($i % 2 === 1) {
                    $src = $sourcesByToken[$part] ?? null;
                    if ($src) {
                        $frag->appendChild(self::createResponsiveEmoteNode($doc, $part, $src));
                        continue;
                    }
                }
                $frag->appendChild($doc->createTextNode($part));
            }
            $node->parentNode->replaceChild($frag, $node);
        }
        return $doc->saveHTML();
    }

    private static function replaceTokensInHtmlPreserveTextWithMap( string $html, array $sourcesByToken ): string {
        if ( !$sourcesByToken ) {
            return $html;
        }

        $html = preg_replace_callback(
            '~<emote\b[^>]*\bname=(["\'])(.*?)\1[^>]*/?>~i',
            static function ( array $matches ) use ( $sourcesByToken ): string {
                $token = $matches[2];
                $src = $sourcesByToken[$token] ?? null;
                return $src ? self::renderResponsiveEmoteHtml( $token, $src ) : $matches[0];
            },
            $html
        ) ?? $html;

        $parts = preg_split( '/(<[^>]+>)/', $html, -1, PREG_SPLIT_DELIM_CAPTURE );
        if ( $parts === false ) {
            return $html;
        }

        $tokens = array_keys( $sourcesByToken );
        if ( !$tokens ) {
            return $html;
        }

        $pattern = '~(?<![\pL\pN_])(' . implode( '|', array_map( static fn( $t ) => preg_quote( $t, '~' ), $tokens ) ) . ')(?![\pL\pN_])~u';
        foreach ( $parts as $i => $part ) {
            if ( $i % 2 === 0 && $part !== '' ) {
                $parts[$i] = preg_replace_callback(
                    $pattern,
                    static function ( array $matches ) use ( $sourcesByToken ): string {
                        $token = $matches[1];
                        $src = $sourcesByToken[$token] ?? null;
                        return $src ? self::renderResponsiveEmoteHtml( $token, $src ) : $matches[0];
                    },
                    $part
                ) ?? $part;
            }
        }

        return implode( '', $parts );
    }

    private static function renderResponsiveEmoteHtml( string $alt, array $src ): string {
        $style = 'vertical-align:-0.2em;width:1.1em;height:1.1em';

        if ( $src['kind'] === 'svg' && !empty( $src['svg'] ) ) {
            $srcset = [ $src['x1'] . ' 1x' ];
            if ( !empty( $src['x2'] ) ) {
                $srcset[] = $src['x2'] . ' 2x';
            }
            if ( !empty( $src['x3'] ) ) {
                $srcset[] = $src['x3'] . ' 3x';
            }

            return Html::rawElement(
                'picture',
                [],
                Html::rawElement( 'source', [ 'type' => 'image/svg+xml', 'srcset' => $src['svg'] ] ) .
                Html::rawElement( 'img', [
                    'class' => 'mw-emote',
                    'alt' => $alt,
                    'loading' => 'lazy',
                    'decoding' => 'async',
                    'style' => $style,
                    'src' => $src['x1'],
                    'srcset' => implode( ', ', $srcset ),
                ] )
            );
        }

        $srcset = [ $src['x1'] . ' 1x' ];
        if ( !empty( $src['x2'] ) ) {
            $srcset[] = $src['x2'] . ' 2x';
        }
        if ( !empty( $src['x3'] ) ) {
            $srcset[] = $src['x3'] . ' 3x';
        }

        return Html::rawElement( 'img', [
            'class' => 'mw-emote',
            'alt' => $alt,
            'loading' => 'lazy',
            'decoding' => 'async',
            'style' => $style,
            'src' => $src['x1'],
            'srcset' => implode( ', ', $srcset ),
        ] );
    }
    public static function onRegistration(): void {
		$config = MediaWikiServices::getInstance()->getMainConfig();

		if ( !$config->get( 'ContinuumPoweredByBadges' ) ) {
			return;
		}


		$scriptPath = $GLOBALS['wgScriptPath'] ?? '';
		$base = rtrim( $scriptPath, '/' ) . '/extensions/ContinuumForumEmotes/resources/assets';

		$GLOBALS['wgFooterIcons']['poweredby'] ??= [];

		$GLOBALS['wgFooterIcons']['poweredby']['continuum-universes'] = [
			'src' => "$base/poweredby-continuum.svg",
			'url' => 'https://continuum-universes.com/',
			'alt' => 'Powered by Continuum',
		];
	}
}
