<?php

namespace ContinuumUniverses\ForumEmotes\Parsoid;

use Wikimedia\Parsoid\Ext\ExtensionModule;

class EmoteModule implements ExtensionModule
{
    public function getConfig(): array
    {
        return [
            'name' => 'forumemotes',
            'tags' => [
                ['name' => 'emote', 'handler' => EmoteTag::class],
            ],
        ];
    }
}
