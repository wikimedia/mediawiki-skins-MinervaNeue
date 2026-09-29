<?php
namespace MediaWiki\Tests\Structure;

use MediaWiki\Context\RequestContext;
use MediaWiki\Skin\Skin;
use MediaWiki\Title\Title;
use MediaWiki\User\User;
use MobileContext;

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
