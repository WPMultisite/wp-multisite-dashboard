<?php
/**
 * Deterministic third-party & editor page bypass guard for the modern admin skin.
 *
 * Guarantees the optional Phase 2 admin skin never touches `.wenpai-app` settings pages,
 * WooCommerce, Elementor, Bisheng editor, Gutenberg block editor, Customizer, or users
 * who opted into native WordPress admin fallback.
 *
 * @package WPMU_Dashboard\Skin
 * @since   2.0.0
 */

namespace WPMU_Dashboard\Skin;

use WPMU_Dashboard\Core\Options;

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPMUD_UNIT_TEST' ) ) {
	exit;
}

/**
 * Evaluates whether the modern multisite admin skin should be bypassed on the current screen.
 */
final class BypassGuard {

	/** Page slug prefixes belonging to `.wenpai-app` plugin consoles. */
	private const WENPAI_PAGE_PREFIXES = array(
		'wenpai-',
		'wpcy',
		'wpslug',
		'wpsss',
		'wpmind',
		'wpavatar',
		'wpcomments',
		'wpicp',
		'wpbridge',
		'wpbee',
		'wpmud-',
		'wpmultisite-',
		'domain-mapping',
		'domains',
		'dm_domains_admin',
		'wpcaptcha',
		'feimail-',
		'msd-settings',
		'wpdocs',
		'wpfonts',
		'wpmaps',
		'wpphoto',
		'wpdate',
		'wp-chinese-converter',
		'cyberforums-connect',
		'wei-',
	);

	/** Kit body classes emitted by Wenpai_Admin_Loader for full `.wenpai-app` screens. */
	private const WENPAI_BODY_CLASSES = array(
		'wenpai-ui-page',
		'wenpai-ui-4',
	);

	/** WooCommerce post types that render custom React/legacy commerce UIs. */
	private const WOOCOMMERCE_POST_TYPES = array(
		'shop_order',
		'shop_order_placehold',
		'shop_coupon',
		'shop_subscription',
		'product',
	);

	/**
	 * Registers admin_body_class hook for Phase 2 skin consumption.
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		if ( function_exists( 'add_filter' ) ) {
			add_filter( 'admin_body_class', array( $this, 'filter_admin_body_class' ), 30 );
		}
	}

	/**
	 * Appends `wpmud-skin-active` or `wpmud-skin-bypass` deterministically to admin body class.
	 *
	 * @param string               $classes Existing admin body classes.
	 * @param array<string, mixed> $context Optional explicit context (used in tests).
	 * @return string
	 */
	public function filter_admin_body_class( string $classes, array $context = array() ): string {
		if ( ! array_key_exists( 'body_classes', $context ) ) {
			$context['body_classes'] = $classes;
		}
		$decision = $this->explain_decision( $context );
		if ( $decision['apply_skin'] ) {
			return trim( $classes . ' wpmud-skin-active' );
		}
		return trim( $classes . ' wpmud-skin-bypass' );
	}

	/**
	 * Returns true when the admin skin MUST be bypassed on the current/given screen.
	 *
	 * @param array<string, mixed> $context Optional screen context override.
	 * @return bool
	 */
	public function should_bypass( array $context = array() ): bool {
		$decision = $this->explain_decision( $context );
		return (bool) $decision['bypass'];
	}

	/**
	 * Evaluates bypass rules in deterministic priority order and explains the reason.
	 *
	 * @param array<string, mixed> $context Optional explicit screen context.
	 * @return array{apply_skin: bool, bypass: bool, reason: string}
	 */
	public function explain_decision( array $context = array() ): array {
		$ctx = $this->normalize_context( $context );

		if ( defined( 'WPMUD_DISABLE_SKIN' ) && WPMUD_DISABLE_SKIN ) {
			return $this->bypass( 'constant_disabled' );
		}
		if ( 'off' === strtolower( $ctx['query_skin'] ) || '0' === $ctx['query_skin'] ) {
			return $this->bypass( 'query_emergency_off' );
		}
		if ( ! (bool) Options::get( 'skin_enabled', true ) ) {
			return $this->bypass( 'setting_disabled' );
		}
		if ( Options::is_skin_disabled_for_user( $ctx['user_id'] ) ) {
			return $this->bypass( 'user_preference_disabled' );
		}
		if ( 'customize.php' === $ctx['pagenow'] || 'customize' === $ctx['screen_id'] ) {
			return $this->bypass( 'customizer' );
		}
		if ( $ctx['is_block_editor'] ) {
			return $this->bypass( 'block_editor' );
		}
		if ( $this->is_wenpai_app_context( $ctx ) ) {
			return $this->bypass( 'wenpai_app' );
		}
		if ( $this->is_woocommerce_context( $ctx ) ) {
			return $this->bypass( 'woocommerce' );
		}
		if ( $this->is_elementor_context( $ctx ) ) {
			return $this->bypass( 'elementor' );
		}
		if ( $this->is_bisheng_context( $ctx ) ) {
			return $this->bypass( 'bisheng_editor' );
		}
		if ( function_exists( 'apply_filters' ) && (bool) apply_filters( 'wpmud_bypass_skin', false, $ctx ) ) {
			return $this->bypass( 'filter_override' );
		}

		return array(
			'apply_skin' => true,
			'bypass'     => false,
			'reason'     => 'eligible',
		);
	}

	/**
	 * Builds normalized screen context from WordPress globals merged with overrides.
	 *
	 * @param array<string, mixed> $override Explicit overrides.
	 * @return array<string, mixed>
	 */
	private function normalize_context( array $override ): array {
		global $pagenow;

		$screen          = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$screen_id       = is_object( $screen ) && isset( $screen->id ) ? (string) $screen->id : '';
		$screen_base     = is_object( $screen ) && isset( $screen->base ) ? (string) $screen->base : '';
		$post_type       = is_object( $screen ) && isset( $screen->post_type ) ? (string) $screen->post_type : '';
		$is_block_editor = is_object( $screen ) && method_exists( $screen, 'is_block_editor' ) && (bool) $screen->is_block_editor();

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only routing context inspection.
		$page       = isset( $_GET['page'] ) && is_string( $_GET['page'] ) ? strtolower( trim( $_GET['page'] ) ) : '';
		$action     = isset( $_GET['action'] ) && is_string( $_GET['action'] ) ? strtolower( trim( $_GET['action'] ) ) : '';
		$query_skin = isset( $_GET['wpmud_skin'] ) && is_string( $_GET['wpmud_skin'] ) ? trim( $_GET['wpmud_skin'] ) : '';
		$bisheng_ed = ! empty( $_GET['bisheng_editor'] ) || ! empty( $_GET['bisheng'] );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$defaults = array(
			'pagenow'         => is_string( $pagenow ?? null ) ? strtolower( $pagenow ) : '',
			'screen_id'       => strtolower( $screen_id ),
			'screen_base'     => strtolower( $screen_base ),
			'post_type'       => strtolower( $post_type ),
			'page'            => $page,
			'action'          => $action,
			'query_skin'      => $query_skin,
			'is_block_editor' => $is_block_editor,
			'is_wenpai_app'   => false,
			'body_classes'    => '',
			'is_bisheng'      => $bisheng_ed,
			'user_id'         => function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0,
		);

		$merged = array_merge( $defaults, $override );
		foreach ( array( 'pagenow', 'screen_id', 'screen_base', 'post_type', 'page', 'action', 'query_skin', 'body_classes' ) as $sk ) {
			$merged[ $sk ] = strtolower( trim( (string) $merged[ $sk ] ) );
		}
		$merged['is_block_editor'] = ! empty( $merged['is_block_editor'] );
		$merged['is_wenpai_app']   = ! empty( $merged['is_wenpai_app'] );
		$merged['is_bisheng']      = ! empty( $merged['is_bisheng'] );
		$merged['user_id']         = (int) $merged['user_id'];

		return $merged;
	}

	private function is_wenpai_app_context( array $ctx ): bool {
		if ( $ctx['is_wenpai_app'] ) {
			return true;
		}
		if ( '' !== $ctx['body_classes'] ) {
			$padded = ' ' . $ctx['body_classes'] . ' ';
			foreach ( self::WENPAI_BODY_CLASSES as $cls ) {
				if ( false !== strpos( $padded, ' ' . $cls . ' ' ) ) {
					return true;
				}
			}
		}
		if ( function_exists( 'wp_style_is' ) && wp_style_is( 'wenpai-admin-ui', 'enqueued' ) ) {
			return true;
		}
		$prefixes = self::WENPAI_PAGE_PREFIXES;
		if ( function_exists( 'apply_filters' ) ) {
			$filtered = apply_filters( 'wpmud_wenpai_app_page_prefixes', $prefixes );
			if ( is_array( $filtered ) ) {
				$prefixes = $filtered;
			}
		}
		foreach ( $prefixes as $prefix ) {
			$p = strtolower( (string) $prefix );
			if ( '' !== $p && ( 0 === strpos( $ctx['page'], $p ) || false !== strpos( $ctx['screen_id'], $p ) ) ) {
				return true;
			}
		}
		return false;
	}

	private function is_woocommerce_context( array $ctx ): bool {
		if ( in_array( $ctx['post_type'], self::WOOCOMMERCE_POST_TYPES, true ) ) {
			return true;
		}
		if ( 0 === strpos( $ctx['page'], 'wc-' ) || 0 === strpos( $ctx['page'], 'woocommerce' ) ) {
			return true;
		}
		return false !== strpos( $ctx['screen_id'], 'woocommerce' ) || false !== strpos( $ctx['screen_id'], 'wc-orders' );
	}

	private function is_elementor_context( array $ctx ): bool {
		if ( 'elementor' === $ctx['action'] || 'elementor_library' === $ctx['post_type'] ) {
			return true;
		}
		return false !== strpos( $ctx['page'], 'elementor' ) || false !== strpos( $ctx['screen_id'], 'elementor' );
	}

	private function is_bisheng_context( array $ctx ): bool {
		if ( $ctx['is_bisheng'] || 'bisheng' === $ctx['action'] || 'bisheng_edit' === $ctx['action'] ) {
			return true;
		}
		return false !== strpos( $ctx['page'], 'bisheng' ) || false !== strpos( $ctx['screen_id'], 'bisheng' );
	}

	private function bypass( string $reason ): array {
		return array(
			'apply_skin' => false,
			'bypass'     => true,
			'reason'     => $reason,
		);
	}
}
