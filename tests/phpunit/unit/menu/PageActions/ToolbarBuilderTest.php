<?php

namespace MediaWiki\Minerva;

use MediaWiki\Context\RequestContext;
use MediaWiki\HookContainer\HookContainer;
use MediaWiki\Message\Message;
use MediaWiki\Minerva\Menu\PageActions\ToolbarBuilder;
use MediaWiki\Minerva\Permissions\IMinervaPagePermissions;
use MediaWiki\Minerva\Skins\SkinUserPageHelper;
use MediaWiki\Output\OutputPage;
use MediaWiki\Title\Title;
use MediaWiki\User\User;
use MediaWikiUnitTestCase;

/**
 * @group MinervaNeue
 * @coversDefaultClass \MediaWiki\Minerva\Menu\PageActions\ToolbarBuilder
 */
class ToolbarBuilderTest extends MediaWikiUnitTestCase {
	private function makeBuilder( array $skinOptionsOverrides = [] ) {
		$title = $this->createMock( Title::class );
		$outputPage = $this->createMock( OutputPage::class );
		$loginTitle = $this->createMock( Title::class );
		$loginTitle->method( 'getLocalURL' )->willReturn( '' );
		$user = $this->createMock( User::class );
		$ctx = $this->createMock( RequestContext::class );
		$msg = $this->createMock( Message::class );
		$ctx->method( 'msg' )->willReturn( $msg );
		$ctx->method( 'getOutput' )->willReturn( $outputPage );
		$permissions = $this->createMock( IMinervaPagePermissions::class );
		$relevantUserPageHelper = $this->createMock( SkinUserPageHelper::class );
		$languagesHelper = $this->createMock( LanguagesHelper::class );
		$hookContainer = $this->createMock( HookContainer::class );
		$permissions->method( 'isAllowed' )->willReturn( true );
		$relevantUserPageHelper->method( 'isUserPageAccessibleToCurrentUser' )->willReturn( false );

		$skinOptions = new SkinOptions(
			$hookContainer,
			$relevantUserPageHelper
		);
		$skinOptions->setMultiple( $skinOptionsOverrides );

		return new ToolbarBuilder(
			$title,
			$user,
			$ctx,
			$permissions,
			$skinOptions,
			$relevantUserPageHelper,
			$languagesHelper,
			$loginTitle
		);
	}

	/**
	 * @covers ::getGroup
	 */
	public function testGetGroup() {
		$builder = $this->makeBuilder();
		$group = $builder->getGroup(
			[
				'unwatch' => [
					'href' => '#',
					'text' => 'watch',
					'class' => 'watch-link',
				],
				'ext-action-no-icon' => [
					'href' => '?ext-action-no-icon',
					'text' => 'an action via a hook from an extension without an icon',
					'class' => 'custom',
				],
				// This is currently not supported.
				// Actions with exception of watchstar are expected to appear in a dropdown menu.
				'ext-action-icon' => [
					'href' => '?ext-action-icon',
					'text' => 'an action via a hook from an extension with an icon',
					'class' => 'custom',
				],
			],
			[
				'history' => [
					'icon' => 'clock',
					'href' => '?action=history',
					'text' => 'history',
					'class' => 'history-link',
				],
				've-edit' => [
					'href' => '?action=vedit',
					'text' => 'vedit',
					'class' => 'edit-link',
				],
				'viewsource' => [
					'href' => '?action=view',
					'text' => 'view source',
					'class' => 'edit-link',
				],
				'edit' => [
					'href' => '?action=edit',
					'text' => 'edit',
					'class' => 'edit-link',
				],
				'ext-view-no-icon' => [
					'href' => '?ext-view-no-icon',
					'text' => 'a view via a hook from an extension without an icon',
					'class' => 'custom',
				],
				'ext-view-icon' => [
					'href' => '?ext-view-icon',
					'icon' => 'globe',
					'text' => 'a view via a hook from an extension with an icon',
					'class' => 'custom',
					'array-attributes' => [
						[
							'key' => 'data-mw-foo',
							'value' => '1'
						]
					]
				],
			]
		);

		$entries = $group->getEntries();
		$this->assertCount( 7, $entries );
		$this->assertSame( 'language-selector', $entries[0]['name'], 'check language presence' );
		$this->assertSame( 'page-actions-watch', $entries[1]['name'], 'check watchstar presence' );
		$this->assertSame( 'page-actions-history', $entries[2]['name'], 'check history presence' );
		$this->assertSame( 'page-actions-ve-edit', $entries[3]['name'], 'check ve presence' );
		$this->assertSame( 'page-actions-viewsource', $entries[4]['name'], 'check view source presence' );
		$this->assertSame( 'page-actions-edit', $entries[5]['name'], 'check edit wikitext presence' );
		$this->assertSame(
			'page-actions-ext-view-icon',
			$entries[6]['name'],
			'check the view with an icon declaration got added and the one without got ignored' );

		$viewAttributes = $entries[6]['components'][0]['array-attributes'];
		$viewAttributeKeys = array_map( static function ( $attrValueDef ) {
			return $attrValueDef[ 'key' ];
		}, $viewAttributes );
		$this->assertContains(
			'data-mw-foo',
			$viewAttributeKeys,
			'check the data attributes got copied over (T394560)' );
	}

	/**
	 * @covers ::getGroup
	 */
	public function testGetGroupMinimalModeWatchFallback() {
		$builder = $this->makeBuilder( [ SkinOptions::MINIMAL => true ] );
		$group = $builder->getGroup(
			[],
			[
				'edit' => [
					'href' => '?action=edit',
					'text' => 'edit',
				],
			]
		);

		$entries = $group->getEntries();
		$this->assertCount( 2, $entries );
		$this->assertSame( 'page-actions-edit', $entries[0]['name'] );
		$this->assertSame( 'page-actions-watch', $entries[1]['name'] );
	}

	/**
	 * @covers ::getGroup
	 */
	public function testGetGroupMinimalModeBookmark() {
		$builder = $this->makeBuilder( [ SkinOptions::MINIMAL => true ] );
		$group = $builder->getGroup(
			[],
			[
				'edit' => [
					'href' => '?action=edit',
					'text' => 'edit',
				],
				'bookmark' => [
					'href' => '?action=bookmark',
					'icon' => 'bookmark',
					'text' => 'bookmark',
				],
			]
		);

		$entries = $group->getEntries();
		$this->assertCount( 2, $entries );
		$this->assertSame( 'page-actions-edit', $entries[0]['name'] );
		$this->assertSame( 'page-actions-bookmark', $entries[1]['name'] );
		$this->assertSame(
			'ca-bookmark',
			$this->getEntryId( $entries[1] ),
			'check the ID that ReadingLists scripts rely on'
		);
	}

	/**
	 * @covers ::getGroup
	 */
	public function testGetGroupMinimalModeUnwatch() {
		$builder = $this->makeBuilder( [ SkinOptions::MINIMAL => true ] );
		$group = $builder->getGroup(
			[],
			[
				'unwatch' => [
					'href' => '?action=unwatch',
					'icon' => 'unStar',
					'text' => 'unwatch',
				],
			]
		);

		$entries = $group->getEntries();
		$this->assertCount( 1, $entries );
		$this->assertSame( 'page-actions-unwatch', $entries[0]['name'] );
		$this->assertSame( 'ca-unwatch', $this->getEntryId( $entries[0] ) );
	}

	/**
	 * @covers ::getGroup
	 */
	public function testGetGroupMinimalModeSubscribeFromActions() {
		$builder = $this->makeBuilder( [ SkinOptions::MINIMAL => true ] );
		$group = $builder->getGroup(
			[
				'dt-page-subscribe' => [
					'href' => '?action=dtsubscribe',
					'icon' => 'bell',
					'text' => 'subscribe',
				],
			],
			[]
		);

		$entries = $group->getEntries();
		$this->assertCount( 1, $entries );
		$this->assertSame( 'page-actions-dt-page-subscribe', $entries[0]['name'] );
		$this->assertSame( 'ca-dt-page-subscribe', $this->getEntryId( $entries[0] ) );
	}

	/**
	 * @param array $entry as returned by Group::getEntries
	 * @return string|null the HTML ID of the entry's first component
	 */
	private function getEntryId( array $entry ): ?string {
		$attributes = $entry['components'][0]['array-attributes'];
		return array_column( $attributes, 'value', 'key' )['id'] ?? null;
	}
}
