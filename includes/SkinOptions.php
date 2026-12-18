<?php
/**
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 2 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License along
 * with this program; if not, write to the Free Software Foundation, Inc.,
 * 51 Franklin Street, Fifth Floor, Boston, MA 02110-1301, USA.
 * http://www.gnu.org/copyleft/gpl.html
 *
 * @file
 */
namespace MediaWiki\Minerva;

use MediaWiki\HookContainer\HookContainer;
use MediaWiki\MediaWikiServices;
use MediaWiki\Minerva\Hooks\HookRunner;
use MediaWiki\Minerva\Skins\SkinMinerva;
use MediaWiki\Minerva\Skins\SkinUserPageHelper;
use MediaWiki\Skin\Skin;
use MobileContext;
use OutOfBoundsException;

/**
 * A wrapper for all available Skin options.
 */
final class SkinOptions {

	public const MOBILE_OPTIONS = 'mobileOptionsLink';
	public const CATEGORIES = 'categories';
	public const PAGE_ISSUES = 'pageIssues';
	public const TALK_AT_TOP = 'talkAtTop';
	public const SHOW_DONATE = 'donate';
	public const SHOW_DONATE_BANNER = 'donateBanner';
	public const HISTORY_IN_PAGE_ACTIONS = 'historyInPageActions';
	public const TOOLBAR_SUBMENU = 'overflowSubmenu';
	public const TABS_ON_SPECIALS = 'tabsOnSpecials';
	public const MAIN_MENU_EXPANDED = 'mainMenuExpanded';
	public const MINIMAL = 'minimal';
	public const HOME_BUTTON = 'homeButton';

	/**
	 * Note stable skin options default to true for desktop-Minerva and are expected to be
	 * overridden on mobile.
	 * @var array skin specific options, initialized with default values
	 */
	private array $skinOptions = [
		self::SHOW_DONATE_BANNER => false,
		self::SHOW_DONATE => true,
		/**
		 * Whether the main menu should include a link to
		 * Special:Preferences of Special:MobileOptions
		 */
		self::MOBILE_OPTIONS => false,
		/** Whether a categories button should appear at the bottom of the skin. */
		self::CATEGORIES => false,
		/** requires a wiki using Template:Ambox */
		self::PAGE_ISSUES => false,
		/** no extension requirements */
		self::TALK_AT_TOP => true,
		/**
		 * Whether to show the history link in the page actions for the user.
		 * The page can also enable it, see $pageOptions.
		 * No extension requirements.
		 */
		self::HISTORY_IN_PAGE_ACTIONS => true,
		/** no extension requirements */
		self::TOOLBAR_SUBMENU => true,
		/** Whether to show tabs on special pages */
		self::TABS_ON_SPECIALS => true,
		/** whether to show a main menu with additional items */
		self::MAIN_MENU_EXPANDED => true,
		/** whether to show a minimal/simplified header & toolbelt */
		self::MINIMAL => false,
		/**
		 * Whether to show a Home button after the search button in the header.
		 * Used by the Home navigation experiment in Extension:GrowthExperiments (T446355).
		 */
		self::HOME_BUTTON => false,
	];

	/**
	 * Options that the page enables for every user, in addition to the above options.
	 * These options are applied globally for the current page, regardless of the user.
	 * @var array<string,bool>
	 */
	private array $pageOptions = [];

	public function __construct(
		private readonly HookContainer $hookContainer,
		private readonly SkinUserPageHelper $skinUserPageHelper,
	) {
	}

	/**
	 * Override an existing option or options with new values.
	 * This does not disable an option that is set in $pageOptions.
	 */
	public function setMultiple( array $options ): void {
		foreach ( $options as $option => $value ) {
			if ( !array_key_exists( $option, $this->skinOptions ) ) {
				throw new OutOfBoundsException( "SkinOption $option is not defined" );
			}
		}
		$this->skinOptions = array_merge( $this->skinOptions, $options );
	}

	/**
	 * Return whether a skin option is truthy, for the user or for the page.
	 * Should be one of self:* constants
	 * @param string $key
	 * @return bool
	 */
	public function get( string $key ): bool {
		return $this->isEnabledForUser( $key ) || $this->isRequiredByPage( $key );
	}

	/**
	 * Return whether a skin option is enabled for the user.
	 * TODO: TALK_AT_TOP and TOOLBAR_SUBMENU also depend on the page here.
	 * Move that part to $pageOptions, like HISTORY_IN_PAGE_ACTIONS.
	 * @param string $key
	 * @return bool
	 */
	public function isEnabledForUser( string $key ): bool {
		if ( !array_key_exists( $key, $this->skinOptions ) ) {
			throw new OutOfBoundsException( "SkinOption $key doesn't exist" );
		}
		return $this->skinOptions[$key];
	}

	/**
	 * Return whether the page enables a skin option for every user.
	 * @param string $key
	 * @return bool
	 */
	public function isRequiredByPage( string $key ): bool {
		return $this->pageOptions[$key] ?? false;
	}

	/**
	 * Get all skin options
	 */
	public function getAll(): array {
		$options = [];
		foreach ( array_keys( $this->skinOptions ) as $key ) {
			$options[$key] = $this->get( $key );
		}
		return $options;
	}

	/**
	 * Return whether any of the skin options have been set
	 */
	public function hasSkinOptions(): bool {
		foreach ( $this->getAll() as $key => $val ) {
			if ( $val ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Set the skin options for Minerva
	 *
	 * @param MobileContext $mobileContext
	 * @param Skin $skin
	 */
	public function setMinervaSkinOptions(
		MobileContext $mobileContext, Skin $skin
	): void {
		// setSkinOptions is not available
		if ( $skin instanceof SkinMinerva ) {
			$featuresManager = MediaWikiServices::getInstance()
				->getService( 'MobileFrontend.FeaturesManager' );
			$title = $skin->getTitle();

			// T245162 - this should only apply if the context relates to a page view.
			// Examples:
			// - parsing wikitext during an REST response
			// - a ResourceLoader response
			if ( $title !== null ) {
				// T232653: TALK_AT_TOP, HISTORY_IN_PAGE_ACTIONS, TOOLBAR_SUBMENU should
				// be true on user pages and user talk pages for all users
				$this->skinUserPageHelper
					->setContext( $mobileContext )
					->setTitle(
						$title->inNamespace( NS_USER_TALK ) ? $title->getSubjectPage() : $title
					);

				$isDiffLink = $mobileContext->getRequest()->getCheck( 'diff' );
				$isUserPage = $this->skinUserPageHelper->isUserPage();
				$isUserPageAccessible = $this->skinUserPageHelper->isUserPageAccessibleToCurrentUser();
				$isUserPageOrUserTalkPage = $isUserPage && $isUserPageAccessible;

				// The page of a hidden user is not counted here, for any viewer.
				// So the page option is the same for every user, and does not
				// reveal that the account exists (T120883).
				// Known limitation: a user with the hideuser right only gets the history link
				// if $wgMinervaHistoryInPageActions is enabled for them.
				$pageUser = $this->skinUserPageHelper->getPageUser();
				$isVisibleUserPage = $pageUser !== null && !$pageUser->isHidden();
				$requiresHistoryLink = $isVisibleUserPage || $isDiffLink;
			} else {
				// If no title this must be false
				$isUserPageOrUserTalkPage = false;
				$requiresHistoryLink = false;
			}

			$advancedMenu = $featuresManager->isFeatureAvailableForCurrentUser(
				'MinervaAdvancedMainMenu'
			);

			$this->pageOptions = [
				self::HISTORY_IN_PAGE_ACTIONS => $requiresHistoryLink,
			];

			$this->setMultiple( [
				self::SHOW_DONATE_BANNER => $featuresManager->isFeatureAvailableForCurrentUser( 'MinervaDonateBanner' ),
				self::SHOW_DONATE => $featuresManager->isFeatureAvailableForCurrentUser( 'MinervaDonateLink' ),
				self::TALK_AT_TOP => $isUserPageOrUserTalkPage ?
					true : $featuresManager->isFeatureAvailableForCurrentUser( 'MinervaTalkAtTop' ),
				self::CATEGORIES
					=> $featuresManager->isFeatureAvailableForCurrentUser( 'MinervaShowCategories' ),
				self::PAGE_ISSUES
					=> $featuresManager->isFeatureAvailableForCurrentUser( 'MinervaPageIssuesNewTreatment' ),
				self::MOBILE_OPTIONS => true,
				self::MAIN_MENU_EXPANDED => $advancedMenu,
				self::HISTORY_IN_PAGE_ACTIONS
					=> $featuresManager->isFeatureAvailableForCurrentUser( 'MinervaHistoryInPageActions' ),
				self::TOOLBAR_SUBMENU => $isUserPageOrUserTalkPage ?
					true : $featuresManager->isFeatureAvailableForCurrentUser(
						Hooks::FEATURE_OVERFLOW_PAGE_ACTIONS
					),
				self::TABS_ON_SPECIALS => true,
				self::MINIMAL => false,
				self::HOME_BUTTON => false,
			] );
			( new HookRunner( $this->hookContainer ) )->onSkinMinervaOptionsInit( $skin, $this );
		}
	}
}
