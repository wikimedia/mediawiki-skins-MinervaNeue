<?php
namespace MediaWiki\Tests\Structure;

use MediaWiki\Context\RequestContext;
use MediaWiki\Minerva\Permissions\IMinervaPagePermissions;
use MediaWiki\Request\FauxRequest;
use MediaWiki\Skin\Skin;
use MediaWiki\Skin\SkinTemplate;
use MediaWiki\Title\Title;
use MediaWiki\User\User;
use MobileContext;
use Wikimedia\TestingAccessWrapper;

/**
 * @group Database
 * @coversNothing
 */
class LoggedInUserCacheabilityMinervaTest extends LoggedInUserCacheabilityTest {
	 /**
	  * @inheritDoc
	  */
	protected function prepareSkin( string $skinName, Title $title, User $user ): Skin {
		$skin = parent::prepareSkin( $skinName, $title, $user );
		$this->activateMobileSkin( $skin );
		return $skin;
	}

	public function getSkin(): string {
		return 'minerva';
	}

	/**
	 * The history link in the page actions, and the two classes for its layout (T444332).
	 * The html class is for the user. The body class is for the page.
	 *
	 * @dataProvider provideHistoryLinkCases
	 */
	public function testHistoryLinkClasses(
		string $viewerType, string $pageType, bool $htmlClass, bool $bodyClass, bool $historyLink
	): void {
		$this->overrideConfigValue(
			'MinervaHistoryInPageActions',
			[
				'base' => false,
				'loggedin' => true
			]
		);

		$viewer = $this->getTestUserForType( $viewerType );
		$title = $this->getTitleForHistoryLinkCase( $pageType );

		$skin = $this->prepareSkin( $this->getSkin(), $title, $viewer );
		if ( $pageType === 'diff' ) {
			// A diff is a request parameter. Set it, then set the skin options again.
			RequestContext::getMain()->getRequest()->setVal( 'diff', 'prev' );
			$this->activateMobileSkin( $skin );
		}

		$out = $skin->getOutput();
		$skin->initPage( $out );
		$htmlClasses = TestingAccessWrapper::newFromObject( $out )->mAdditionalHtmlClasses;
		$bodyClasses = explode( ' ', $out->getBodyAttributes( $skin )['class'] );
		$permissions = $this->getServiceContainer()->getService( 'Minerva.Permissions' );

		$this->assertSame(
			$htmlClass,
			in_array( 'minerva-user-has-history-link', $htmlClasses ),
			'html class'
		);
		$this->assertSame(
			$bodyClass,
			in_array( 'minerva--history-page-action-enabled', $bodyClasses ),
			'body class'
		);
		$this->assertSame(
			$historyLink,
			$permissions->isAllowed( IMinervaPagePermissions::HISTORY ),
			'history link in the page actions'
		);
	}

	public static function provideHistoryLinkCases(): array {
		return [
			// viewer, page, html class, body class, history link
			'logged out, article' => [ 'anonymous', 'article', false, false, false ],
			'temporary account, article' => [ 'temp', 'article', true, false, true ],
			'named account, article' => [ 'named', 'article', true, false, true ],
			'logged out, user page' => [ 'anonymous', 'userPage', false, true, true ],
			'temporary account, user page' => [ 'temp', 'userPage', true, true, true ],
			'logged out, diff' => [ 'anonymous', 'diff', false, true, true ],
			// The page of a hidden user is like any other page, for every viewer.
			'logged out, hidden user page' => [ 'anonymous', 'hiddenUserPage', false, false, false ],
			'suppressor, hidden user page' => [ 'suppressor', 'hiddenUserPage', true, false, true ],
		];
	}

	private function getTestUserForType( string $viewerType ): User {
		switch ( $viewerType ) {
			case 'temp':
				$this->enableAutoCreateTempUser();
				return $this->getServiceContainer()->getTempUserCreator()
					->create( null, new FauxRequest() )->getUser();
			case 'named':
				return $this->getTestUser()->getUser();
			case 'suppressor':
				return $this->getTestUser( [ 'sysop', 'suppress' ] )->getUser();
			default:
				return new User();
		}
	}

	private function getTitleForHistoryLinkCase( string $pageType ): Title {
		if ( $pageType === 'article' || $pageType === 'diff' ) {
			return $this->getExistingTestPage()->getTitle();
		}

		// The history link needs the page to exist.
		$pageUser = $this->getMutableTestUser()->getUser();
		$title = $pageUser->getUserPage();
		$this->assertStatusGood( $this->editPage( $title, 'User page' ) );

		if ( $pageType === 'hiddenUserPage' ) {
			$status = $this->getServiceContainer()->getBlockUserFactory()->newBlockUser(
				$pageUser,
				$this->getTestUser( [ 'sysop', 'suppress' ] )->getAuthority(),
				'infinity',
				'Hide the account',
				[ 'isHideUser' => true ]
			)->placeBlock();
			$this->assertStatusGood( $status );
		}
		return $title;
	}

	/**
	 * With fragments on, assert that the page HTML is identical
	 * for logged out users and temp accounts.
	 *
	 * @dataProvider provideLoggedOutSkinOptionCases
	 */
	public function testSkinOptionsTemporaryUserVsAnonymous(
		bool $tabsForBase,
		bool $historyForBase,
		bool $moreForBase
	): void {
		$this->overrideConfigValues( [
			'OutputUseFragments' => 'esi',
			'MinervaTalkAtTop' => [ 'base' => $tabsForBase, 'loggedin' => true ],
			'MinervaHistoryInPageActions' => [ 'base' => $historyForBase, 'loggedin' => true ],
			'MinervaOverflowInPageActions' => [ 'base' => $moreForBase, 'loggedin' => true ],
		] );
		$title = $this->getExistingTestPage()->getTitle();
		$tempUser = $this->getTestUserForType( 'temp' );

		$loggedOutHtml = $this->getPageHtml( $title, new User() );
		$tempHtml = $this->getPageHtml( $title, $tempUser );

		$this->assertSame( $loggedOutHtml, $tempHtml );
	}

	public static function provideLoggedOutSkinOptionCases(): array {
		return [
			//
			// phab:T449965
			//
			// 'none enabled' => [ false, false, false ],
			// 'tabs only enabled' => [ true, false, false ],
			// 'View history enabled' => [ false, true, false ],
			// 'More enabled' => [ false, false, true ],
			// 'tabs and View history enabled' => [ true, true, false ],
			// 'tabs and More enabled' => [ true, false, true ],
			// 'View history and More enabled' => [ false, true, true ],
			'all enabled' => [ true, true, true ],
		];
	}

	private function getPageHtml( Title $title, User $user ): string {
		/** @var SkinTemplate $skin */
		$skin = $this->prepareSkin( $this->getSkin(), $title, $user );
		return $skin->generateHTML();
	}

	/**
	 * @inheritDoc
	 */
	protected function activateSkinForOutput( Skin $skin ): void {
		RequestContext::resetMain();
		$context = RequestContext::getMain();
		$context->setUser( $skin->getUser() );
		$context->setTitle( $skin->getTitle() );
		$this->activateMobileSkin( $skin );
	}

	private function activateMobileSkin( Skin $skin ) {
		$services = $this->getServiceContainer();
		MobileContext::resetInstanceForTesting();
		foreach ( [
			'MobileFrontend.Context',
			'MobileFrontend.AMC.Manager',
			'MobileFrontend.AMC.UserMode',
			'MobileFrontend.UserModes',
			'MobileFrontend.FeaturesManager',
		] as $name ) {
			$services->resetServiceForTesting( $name );
		}
		$mobileContext = MobileContext::singleton();
		$mobileContext->setForceMobileView( true );

		// FeaturesManager was just reset above and has no registered features; without
		// re-running this, getFeature('MinervaShowCategories') etc. throw "not defined".
		$hookContainer = $services->getHookContainer();
		$hookContainer->run( 'MobileFrontendFeaturesRegistration', [
			$services->getService( 'MobileFrontend.FeaturesManager' )
		] );
		$hookContainer->run( 'RequestContextCreateSkinMobile', [
			$mobileContext,
			$skin
		] );
	}

	private function forceMobileMode() {
		MobileContext::resetInstanceForTesting();
		$mobileContext = MobileContext::singleton();
		$mobileContext->setForceMobileView( true );
	}

	protected function setUp(): void {
		// Not relevant if no mobile site is being used.
		$this->markTestSkippedIfExtensionNotLoaded( 'MobileFrontend' );
		// Set config to avoid known issues.
		$this->overrideConfigValues( [
			// AMC introduces variance for mobile users so its important
			// to include it in our testing
			'MFAdvancedMobileContributions' => true,
			// T54165: Workaround
			'MinervaTalkAtTop' => [ 'base' => true, 'loggedin' => true ],
			// T443092: Uploads link can vary on user permission if enabled
			'EnableUploads' => false,
		] );
		$this->forceMobileMode();
		parent::setUp();
	}

	protected function tearDown(): void {
		// MobileContext is a plain static singleton, not wired through the service
		// container reset performed by MediaWikiIntegrationTestCase::resetServices(),
		// so any mutation (e.g. setForceMobileView) would otherwise leak into later tests.
		MobileContext::resetInstanceForTesting();
		parent::tearDown();
	}
}
