<?php
namespace ContinuumUniverses\ForumEmotes;

use MediaWiki\CommentStore\CommentStoreComment;
use MediaWiki\Content\Content;
use MediaWiki\Content\IContentHandlerFactory;
use MediaWiki\MediaWikiServices;
use MediaWiki\Revision\SlotRecord;
use MediaWiki\Title\Title;
use MediaWiki\Title\TitleFactory;
use Wikimedia\Rdbms\DBQueryError;

class ContinuumEmoteStore {
	private const PAGE = 'MediaWiki:ForumEmotes.json';

	/**
	 * Load and decode the emote map from MediaWiki:ForumEmotes.json.
	 *
	 * @return array<string, mixed>
	 */
	public static function load(): array {
		$services = MediaWikiServices::getInstance();

		/** @var TitleFactory $titleFactory */
		$titleFactory = $services->getTitleFactory();
		$title = $titleFactory->newFromText( self::PAGE );

		if ( !$title || !$title->exists() ) {
			return [];
		}

		$page = $services->getWikiPageFactory()->newFromTitle( $title );
		$content = $page->getContent();

		if ( !$content ) {
			return [];
		}

		$text = self::contentToText( $services, $content );
		if ( $text === '' ) {
			return [];
		}

		$data = json_decode( $text, true );
		return is_array( $data ) ? $data : [];
	}

	/**
	 * Save the emote map back to MediaWiki:ForumEmotes.json.
	 *
	 * @param array<string, mixed> $map
	 * @param \MediaWiki\User\UserIdentity $user
	 * @param string $summary
	 * @return bool
	 */
	public static function save( array $map, $user, string $summary = '' ): bool {
		$services = MediaWikiServices::getInstance();

		$title = $services->getTitleFactory()->newFromText( self::PAGE );
		if ( !$title ) {
			return false;
		}

		$page = $services->getWikiPageFactory()->newFromTitle( $title );

		$json = json_encode(
			$map,
			JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
		);

		if ( $json === false ) {
			// Encoding failed (should be rare unless invalid UTF-8)
			return false;
		}

		// Prefer JSON content model if available; otherwise wikitext.
		$model = defined( 'CONTENT_MODEL_JSON' ) ? CONTENT_MODEL_JSON : CONTENT_MODEL_WIKITEXT;

		/** @var IContentHandlerFactory $handlerFactory */
		$handlerFactory = $services->getContentHandlerFactory();
		$handler = $handlerFactory->getContentHandler( $model );

		$content = $handler->makeContent( $json, $title );

		// MW 1.45: PageUpdater is the correct modern write path.
		try {
			$updater = $page->newPageUpdater( $user );

			$updater->setContent(
				defined( SlotRecord::class . '::MAIN' ) ? SlotRecord::MAIN : 'main',
				$content
			);

			$comment = CommentStoreComment::newUnsavedComment( $summary );
			$status = $updater->saveRevision( $comment, EDIT_SUPPRESS_RC );

			return $status->isOK();
		} catch ( \Throwable $e ) {
			// Optional: wfDebugLog('ForumEmotes', $e->getMessage());
			return false;
		}
	}

	/**
	 * Convert Content object to text in a model-safe way.
	 */
	private static function contentToText( MediaWikiServices $services, Content $content ): string {
		try {
			// Best: serialize using the content handler (works for many models).
			$handler = $services->getContentHandlerFactory()
				->getContentHandler( $content->getModel() );

			$serialized = $handler->serializeContent( $content );
			if ( is_string( $serialized ) ) {
				return trim( $serialized );
			}
		} catch ( \Throwable $e ) {
			// Fall through to legacy-ish fallback.
		}

		// Fallback: classic helper (kept for safety with older/custom content).
		try {
			$maybe = \ContentHandler::getContentText( $content );
			return is_string( $maybe ) ? trim( $maybe ) : '';
		} catch ( \Throwable $e ) {
			return '';
		}
	}
}
