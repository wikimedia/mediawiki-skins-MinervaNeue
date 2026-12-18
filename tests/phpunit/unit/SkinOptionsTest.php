<?php

namespace MediaWiki\Minerva;

use MediaWiki\HookContainer\HookContainer;
use MediaWiki\Minerva\Skins\SkinUserPageHelper;
use MediaWikiUnitTestCase;
use OutOfBoundsException;
use Wikimedia\TestingAccessWrapper;

/**
 * @package Tests\MediaWiki\Minerva
 * @group MinervaNeue
 * @coversDefaultClass \MediaWiki\Minerva\SkinOptions
 */
class SkinOptionsTest extends MediaWikiUnitTestCase {

	private function newSkinOptions(): SkinOptions {
		return new SkinOptions(
			$this->createMock( HookContainer::class ),
			$this->createMock( SkinUserPageHelper::class )
		);
	}

	/**
	 * @covers ::get
	 * @covers ::getAll
	 * @covers ::setMultiple
	 */
	public function testSettersAndGetters() {
		$options = $this->newSkinOptions();
		$defaultValue = $options->get( SkinOptions::SHOW_DONATE );
		$options->setMultiple( [ SkinOptions::SHOW_DONATE => !$defaultValue ] );

		$allOptions = $options->getAll();

		$this->assertEquals( !$defaultValue, $options->get( SkinOptions::SHOW_DONATE ) );
		$this->assertArrayHasKey( SkinOptions::SHOW_DONATE, $allOptions );
		$this->assertEquals( !$defaultValue, $allOptions[ SkinOptions::SHOW_DONATE ] );
	}

	/**
	 * @covers ::hasSkinOptions
	 */
	public function testHasSkinOptions() {
		$options = $this->newSkinOptions();
		$this->assertTrue( $options->hasSkinOptions() );
		$options->setMultiple( [
			SkinOptions::SHOW_DONATE_BANNER => false,
			SkinOptions::SHOW_DONATE => false,
			SkinOptions::TALK_AT_TOP => false,
			SkinOptions::HISTORY_IN_PAGE_ACTIONS => false,
			SkinOptions::TOOLBAR_SUBMENU => false,
			SkinOptions::MAIN_MENU_EXPANDED => false,
			SkinOptions::TABS_ON_SPECIALS => false,
		] );
		$this->assertFalse( $options->hasSkinOptions() );
	}

	/**
	 * @covers ::get
	 * @covers ::isEnabledForUser
	 * @covers ::isRequiredByPage
	 */
	public function testUserAndPageOptions() {
		$options = $this->newSkinOptions();

		$this->assertTrue( $options->isEnabledForUser( SkinOptions::HISTORY_IN_PAGE_ACTIONS ) );
		$this->assertFalse( $options->isRequiredByPage( SkinOptions::HISTORY_IN_PAGE_ACTIONS ) );
		$this->assertTrue( $options->get( SkinOptions::HISTORY_IN_PAGE_ACTIONS ) );

		$options->setMultiple( [ SkinOptions::HISTORY_IN_PAGE_ACTIONS => false ] );
		$this->assertFalse( $options->isEnabledForUser( SkinOptions::HISTORY_IN_PAGE_ACTIONS ) );
		$this->assertFalse( $options->get( SkinOptions::HISTORY_IN_PAGE_ACTIONS ) );
	}

	/**
	 * @covers ::get
	 * @covers ::getAll
	 * @covers ::isRequiredByPage
	 */
	public function testPageOptions() {
		$options = $this->newSkinOptions();
		$options->setMultiple( [ SkinOptions::HISTORY_IN_PAGE_ACTIONS => false ] );
		TestingAccessWrapper::newFromObject( $options )->pageOptions = [
			SkinOptions::HISTORY_IN_PAGE_ACTIONS => true,
		];

		// The page enables the option, also when it is off for the user.
		$this->assertFalse( $options->isEnabledForUser( SkinOptions::HISTORY_IN_PAGE_ACTIONS ) );
		$this->assertTrue( $options->isRequiredByPage( SkinOptions::HISTORY_IN_PAGE_ACTIONS ) );
		$this->assertTrue( $options->get( SkinOptions::HISTORY_IN_PAGE_ACTIONS ) );
		$this->assertTrue( $options->getAll()[ SkinOptions::HISTORY_IN_PAGE_ACTIONS ] );
	}

	/**
	 * @covers ::get
	 */
	public function testGettingUnknownKeyShouldThrowException() {
		$options = $this->newSkinOptions();
		$this->expectException( OutOfBoundsException::class );
		$options->get( 'non_existing_key' );
	}

	/**
	 * @covers ::get
	 */
	public function testSettingUnknownKeyShouldThrowException() {
		$options = $this->newSkinOptions();
		$this->expectException( OutOfBoundsException::class );
		$options->setMultiple( [
			'non_existing_key' => 1
		] );
	}
}
