<?php
namespace ContinuumUniverses\ForumEmotes;

use HTMLForm;
use MediaWiki\Html\Html;

use MediaWiki\MediaWikiServices;
use SpecialPage;
use MediaWiki\Title\Title;


class SpecialForumEmotes extends SpecialPage {
    public function __construct() {
        parent::__construct( 'ForumEmotes', 'forumemotes-manage' );
    }
    protected function getGroupName(): string {
        return 'poweredbycontinuum';
    }
    public function execute( $subPage ) {
        $this->checkPermissions();
        $this->setHeaders();

        $request = $this->getRequest();
        $user    = $this->getUser();
        $out     = $this->getOutput();

        // Handle delete action
        $action = $request->getVal( 'action' );
        $token  = $request->getVal( 'token' );
        if (
            $action === 'delete' &&
            $token !== null &&
            $this->getUser()->matchEditToken( $request->getVal( 'csrf' ) )
        ) {
            $map = ContinuumEmoteStore::load();
            if ( is_array( $map ) && isset( $map[$token] ) ) {
                unset( $map[$token] );
                ContinuumEmoteStore::save( $map, $user, "Remove emoticon '$token'" );
                $out->addWikiTextAsInterface( "'''Removed''' $token." );
            }
        }

        // Add form
        $formDesc = [
            'token' => [
                'type' => 'text',
                'label-message' => 'forumemotes-form-token',
                'required' => true,
                'maxlength' => 32,
                'validation-callback' => function ( $value ) {
                    // Allow things like ":-)", ";-)", ":lol:", ":good:"
                    if ( mb_strlen( $value ) < 2 ) {
                        return 'Token too short.';
                    }
                    return true;
                }
            ],
            'target' => [
                'type' => 'text',
                'label-message' => 'forumemotes-form-target',
                'help-message' => 'forumemotes-form-help',
                'placeholder' => 'File:Smiley.svg or /w/images/emotes/smiley.svg',
                'required' => true
            ],
            'submit' => [
                'type' => 'submit',
                'default' => $this->msg( 'forumemotes-form-submit' )->text()
            ]
        ];

        $form = HTMLForm::factory( 'ooui', $formDesc, $this->getContext(), 'forumemotes-form' );
        $form->setSubmitCallback( function( $data, $form ) use ( $user ) {
            $map = ContinuumEmoteStore::load();
            if ( !is_array( $map ) ) {
                $map = [];
            }

            $tok = $data['token'];
            $tgt = $data['target'];

            // If "File:" provided, sanity check that the binary exists in the repo
            if ( preg_match( '/^File:/i', $tgt ) ) {
                $file = $this->findFileForTarget( $tgt );
                if ( !$file || !$file->exists() ) {
                    $form->addPostText(
                        Html::warningBox( "File not found: " . htmlspecialchars( $tgt ) )
                    );
                    return false;
                }
            }

            $map[$tok] = $tgt;
            ContinuumEmoteStore::save( $map, $user, "Set emoticon '$tok' -> '$tgt'" );
            return true;
        } );
        $form->setSubmitTextMsg( 'forumemotes-form-submit' );
        $form->show();

        // List current map
        $map = ContinuumEmoteStore::load();
        if ( !is_array( $map ) || !$map ) {
            $out->addWikiTextAsInterface( "''No emoticons defined yet.''" );
            return;
        }

        $rows = '';
        $csrf = $user->getEditToken();

        foreach ( $map as $tok => $tgt ) {
            $display    = htmlspecialchars( $tgt );
            $previewUrl = $this->resolvePreviewUrl( $tgt );

            $del = $this->getPageTitle()->getLocalURL( [
                'action' => 'delete',
                'token'  => $tok,
                'csrf'   => $csrf
            ] );

            $rows .= Html::rawElement( 'tr', [],
                Html::element( 'td', [], $tok ) .
                Html::element( 'td', [], $display ) .
                Html::rawElement( 'td', [],
                    Html::element( 'img', [
                        'src'   => $previewUrl,
                        'alt'   => $tok,
                        // Match the frontend emote baseline/size if you like:
                        'style' => 'height:1.1em;vertical-align:-0.2em'
                    ] )
                ) .
                Html::rawElement( 'td', [],
                    Html::element(
                        'a',
                        [ 'href' => $del, 'class' => 'mw-ui-destructive' ],
                        $this->msg( 'delete' )->text()
                    )
                )
            );
        }

        $table = Html::rawElement(
            'table',
            [ 'class' => 'wikitable' ],
            Html::rawElement(
                'tr',
                [],
                Html::element( 'th', [], 'Token' ) .
                Html::element( 'th', [], 'Target' ) .
                Html::element( 'th', [], 'Preview' ) .
                Html::element( 'th', [], 'Actions' )
            ) . $rows
        );

        $out->addHTML( $table );
    }

    /**
     * Resolve a "target" (either "File:Name.ext" or a direct URL/path)
     * to a preview-safe binary URL. Ensures SVGs use the original blob URL.
     */
    private function resolvePreviewUrl( string $target ): string {
        // Raw http(s) stays as-is
        if ( preg_match( '~^https?://~i', $target ) ) {
            return $target;
        }

        // File:… → actual blob URL (binary)
        if ( preg_match( '/^File:/i', $target ) ) {
            $file = $this->findFileForTarget( $target );
            if ( $file ) {
                return $file->getUrl(); // works for SVG (and raster)
            }
        }

        // Fallback (e.g., /w/images/… path already)
        return $target;
    }

    /**
     * Given a "File:Name.ext" target string, return the File object or null.
     */
    private function findFileForTarget( string $target ) {
        $title = Title::newFromText( $target, \NS_FILE );
        if ( !$title ) {
            return null;
        }
        return MediaWikiServices::getInstance()
            ->getRepoGroup()
            ->findFile( $title );
    }
}
