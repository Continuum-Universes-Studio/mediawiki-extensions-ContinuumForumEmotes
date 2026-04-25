<?php

namespace ContinuumUniverses\ForumEmotes\Parsoid;

// NEWER Parsoid (has ExtensionTag). If this class doesn't exist in your install,
// comment the next line out and use the handler interface version below.
use Wikimedia\Parsoid\Ext\ExtensionTag;

// OLDER Parsoid fallback:
use Wikimedia\Parsoid\Ext\ExtensionTagHandler;
use Wikimedia\Parsoid\Ext\ExtensionModule;

use Wikimedia\Parsoid\Ext\ParsoidExtensionAPI;
use Wikimedia\Parsoid\DOM\Element;

if (class_exists(\Wikimedia\Parsoid\Ext\ExtensionTag::class)) {

    // === Newer API style ===
    class EmoteTag extends ExtensionTag
    {
        public function sourceToDom(ParsoidExtensionAPI $extApi, string $content, array $args)
        {
            $doc  = $extApi->getTopLevelDoc();
            $name = $args['name'] ?? trim($content, ':');

            $span = $doc->createElement('span');
            $span->setAttribute('typeof', 'mw:Extension/emote');
            $span->setAttribute('class', 'fe-emote');
            $span->setAttribute('data-mw', json_encode([
                'name'  => 'emote',
                'attrs' => ['name' => $name],
            ]));

            $img = $doc->createElement('img');
            $img->setAttribute('class', 'fe-emote-img');
            $img->setAttribute('alt', ':' . $name . ':');
            $img->setAttribute('data-token', $name);
            $span->appendChild($img);

            return $span;
        }

        public function domToSource(ParsoidExtensionAPI $extApi, Element $node, array $opts)
        {
            $data = json_decode($node->getAttribute('data-mw') ?? '{}', true) ?: [];
            $name = $data['attrs']['name'] ?? '';
            return $name !== '' ? ':' . $name . ':' : null;
        }
    }
} else {

    // === Older API style ===
    class EmoteTag implements ExtensionTagHandler
    {
        public function sourceToDom(ParsoidExtensionAPI $extApi, string $content, array $args)
        {
            $doc  = $extApi->getTopLevelDoc();
            $name = $args['name'] ?? trim($content, ':');

            $span = $doc->createElement('span');
            $span->setAttribute('typeof', 'mw:Extension/emote');
            $span->setAttribute('class', 'fe-emote');
            $span->setAttribute('data-mw', json_encode([
                'name'  => 'emote',
                'attrs' => ['name' => $name],
            ]));

            $img = $doc->createElement('img');
            $img->setAttribute('class', 'fe-emote-img');
            $img->setAttribute('alt', ':' . $name . ':');
            $img->setAttribute('data-token', $name);
            $span->appendChild($img);

            return $span;
        }

        public function domToSource(ParsoidExtensionAPI $extApi, Element $node, array $opts)
        {
            $data = json_decode($node->getAttribute('data-mw') ?? '{}', true) ?: [];
            $name = $data['attrs']['name'] ?? '';
            return $name !== '' ? ':' . $name . ':' : null;
        }
    }
}
