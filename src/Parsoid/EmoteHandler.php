<?php
namespace ContinuumUniverses\ForumEmotes\Parsoid;

use Wikimedia\Parsoid\Ext\ExtensionModule;
class EmoteHandler extends ExtensionModule implements ExtensionTagHandler
{
    public function getName(): string
    {
        return 'emote';
    }


    /**
     * Convert wikitext to HTML DOM. We support two inputs:
     * 1) canonical <emote name="foo"/>
     * 2) bare text ":foo:" which we wrap into an extension node
     */
    public function wtToDOM($env, $wt, $options)
    {
        // If this is invoked for explicit <emote>, Parsoid builds node from attrs.
        // For raw text containing :token:, we detect and synthesize the node(s).
        $doc = $env->getTopLevelDoc();
        $frag = $doc->createDocumentFragment();


        $text = (string)$wt;
        $pattern = '/:([a-zA-Z0-9_\-]+):/';
        $pos = 0;
        while (preg_match($pattern, $text, $m, PREG_OFFSET_CAPTURE, $pos)) {
            $start = $m[0][1];
            $len = strlen($m[0][0]);
            if ($start > $pos) {
                $frag->appendChild($doc->createTextNode(substr($text, $pos, $start - $pos)));
            }
            $name = $m[1][0];
            $frag->appendChild($this->makeEmoteNode($doc, $name));
            $pos = $start + $len;
        }
        if ($pos < strlen($text)) {
            $frag->appendChild($doc->createTextNode(substr($text, $pos)));
        }
        return $frag;
    }


    /** Create the extension annotated span that VE can see/edit */
    private function makeEmoteNode($doc, string $name): Element
    {
        $span = $doc->createElement('span');
        $span->setAttribute('class', 'fe-emote');
        $span->setAttribute('typeof', 'mw:Extension/emote');
        $span->setAttribute('data-mw', json_encode(['name' => 'emote', 'attrs' => ['name' => $name]]));
        $img = $doc->createElement('img');
        $img->setAttribute('class', 'fe-emote-img');
        $img->setAttribute('alt', ':' . $name . ':');
        // URL filled by client/skins via JS; Parsoid generally avoids absolute asset URLs.
        $img->setAttribute('data-token', $name);
        $span->appendChild($img);
        return $span;
    }


    /**
     * Convert HTML DOM back to wikitext. We serialize emote nodes back to :token:
     */
    public function domToWT($env, $node, $options)
    {
        if ($node instanceof Element && $node->getAttribute('typeof') === 'mw:Extension/emote') {
            $data = json_decode($node->getAttribute('data-mw') ?? '{}', true);
            $name = $data['attrs']['name'] ?? '';
            if ($name !== '') {
                return ':' . $name . ':';
            }
        }
        return null; // defer to default
    }
}
