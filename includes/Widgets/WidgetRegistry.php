<?php
/**
 * Declarative composable widget and edition preset registry.
 *
 * Enforces Scheme 1 gating: default open-source 文派多站点 presets (`standard`, `ops`)
 * are always available; commercial 薇晓朵站群 presets (`enterprise`, `commerce`, `multicity`)
 * unlock ONLY when connected to a weixiaoduo.com account. Disabled widgets execute zero queries.
 *
 * @package WPMU_Dashboard\Widgets
 * @since   2.0.0
 */

namespace WPMU_Dashboard\Widgets;

use WPMU_Dashboard\Core\Options;
use WPMU_Dashboard\Ecosystem\AccountGate;

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPMUD_UNIT_TEST' ) ) {
	exit;
}

/**
 * Manages widget declarations, edition presets, and effective per-scope layouts.
 */
final class WidgetRegistry {

	/** Maximum visible cards surfaced by default under Golden 6-Card Governance. */
	public const GOLDEN_DEFAULT_MAX_CARDS = 6;

	private AccountGate $account_gate;

	/**
	 * External ecosystem widgets registered by sibling WenPai / WPMultisite plugins.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private static array $external_widgets = array();

	public function __construct( AccountGate $account_gate ) {
		$this->account_gate = $account_gate;
	}

	/**
	 * Registers a dashboard widget contributed by a WenPai ecosystem or multisite plugin.
	 *
	 * Sibling plugins (e.g. wp-domain-mapping, wpmultisite-core, wpbee, wpmind) call this
	 * on `wpmu_dashboard_register_widgets` or `init` to contribute network/subsite cards.
	 *
	 * @param array<string, mixed> $widget Widget descriptor (`id`, `scope`, `title`, `callback`, optional `icon`, `column`, `plugin`, `default_enabled`).
	 * @return bool
	 */
	public static function register_external_widget( array $widget ): bool {
		if ( empty( $widget['id'] ) || empty( $widget['title'] ) ) {
			return false;
		}
		$slug = strtolower( (string) preg_replace( '/[^a-z0-9_-]/', '', (string) $widget['id'] ) );
		if ( '' === $slug ) {
			return false;
		}
		self::$external_widgets[ $slug ] = array_merge(
			array(
				'id'              => $slug,
				'scope'           => 'network',
				'title'           => $slug,
				'description'     => '',
				'category'        => 'ecosystem',
				'span'            => 'half',
				'icon'            => 'plugins',
				'column'          => 'side',
				'plugin'          => '',
				'default_enabled' => false,
				'callback'        => null,
			),
			$widget,
			array( 'id' => $slug )
		);
		return true;
	}

	/**
	 * Resets static external widget registry (unit tests only).
	 */
	public static function reset_external_widgets(): void {
		self::$external_widgets = array();
	}

	/**
	 * Returns all declared dashboard presets (open-source + account-gated commercial).
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function get_presets(): array {
		$allowed_commercial = $this->account_gate->get_allowed_commercial_editions();
		$account            = $this->account_gate->get_wxd_account_status();
		$recommended        = $this->account_gate->recommend_preset();
		$presets            = WidgetCatalog::built_in_presets( $allowed_commercial, $account );

		foreach ( $presets as $id => $preset ) {
			$presets[ $id ]['recommended'] = ( $recommended['preset_id'] === $id );
		}

		if ( function_exists( 'apply_filters' ) ) {
			$filtered = apply_filters( 'wpmu_dashboard_presets', $presets, $account );
			if ( is_array( $filtered ) ) {
				foreach ( $filtered as $id => $item ) {
					if ( ! is_array( $item ) || empty( $item['name'] ) ) {
						continue;
					}
					$slug = strtolower( (string) preg_replace( '/[^a-z0-9_-]/', '', (string) $id ) );
					if ( '' === $slug ) {
						continue;
					}
					$tier = isset( $item['tier'] ) && 'weixiaoduo' === $item['tier'] ? 'weixiaoduo' : 'wenpai';
					if ( 'weixiaoduo' === $tier ) {
						$item['unlocked'] = $account['connected'] && ( ! isset( $presets[ $slug ] ) || in_array( $slug, $allowed_commercial, true ) );
					} else {
						$item['unlocked'] = true;
					}
					$presets[ $slug ] = array_merge(
						array(
							'id'              => $slug,
							'tier'            => $tier,
							'name'            => $slug,
							'group_label'     => 'weixiaoduo' === $tier ? __( '薇晓朵站群', 'wp-multisite-dashboard' ) : __( '文派多站点', 'wp-multisite-dashboard' ), // wenpai-lint-disable-line copy-hard-bans -- Weixiaoduo commercial edition terminology (copy-rules-l0 §2)
							'description'     => '',
							'network_widgets' => array( 'kpi_strip', 'site_launchpad' ),
							'subsite_widgets' => array( 'store_kpi_strip', 'quick_shortcuts' ),
							'unlocked'        => 'wenpai' === $tier,
							'lock_reason'     => '',
							'recommended'     => false,
						),
						$item
					);
				}
			}
		}

		return $presets;
	}

	/**
	 * Declares all available composable widgets for network and subsite dashboards.
	 *
	 * @param string $scope Optional filter (`network`, `subsite`, or `all`).
	 * @return array<string, array<string, mixed>>
	 */
	public function get_widgets( string $scope = 'all' ): array {
		if ( function_exists( 'do_action' ) && function_exists( 'did_action' ) && ! did_action( 'wpmu_dashboard_register_widgets' ) ) {
			do_action( 'wpmu_dashboard_register_widgets', $this );
		}
		$widgets = array_merge( WidgetCatalog::built_in_widgets(), self::$external_widgets );

		if ( function_exists( 'apply_filters' ) ) {
			$filtered = apply_filters( 'wpmu_dashboard_widgets', $widgets );
			if ( is_array( $filtered ) ) {
				foreach ( $filtered as $id => $widget ) {
					if ( ! is_array( $widget ) || empty( $widget['title'] ) ) {
						continue;
					}
					$slug = strtolower( (string) preg_replace( '/[^a-z0-9_-]/', '', (string) $id ) );
					if ( '' === $slug ) {
						continue;
					}
					$wscope = isset( $widget['scope'] ) && 'subsite' === $widget['scope'] ? 'subsite' : 'network';
					$widgets[ $slug ] = array_merge(
						array(
							'id'              => $slug,
							'scope'           => $wscope,
							'title'           => $slug,
							'description'     => '',
							'category'        => 'custom',
							'span'            => 'half',
							'icon'            => 'plugins',
							'column'          => '',
							'plugin'          => '',
							'default_enabled' => false,
							'callback'        => null,
						),
						$widget
					);
				}
			}
		}

		if ( 'network' === $scope || 'subsite' === $scope ) {
			return array_filter(
				$widgets,
				static function ( array $w ) use ( $scope ): bool {
					return $w['scope'] === $scope;
				}
			);
		}
		return $widgets;
	}

	/**
	 * Validates whether the current network is allowed to activate a given preset.
	 *
	 * @param string $preset_id Candidate preset ID.
	 * @return array{allowed: bool, code: string, message: string}
	 */
	public function can_select_preset( string $preset_id ): array {
		$presets = $this->get_presets();
		if ( ! isset( $presets[ $preset_id ] ) ) {
			return array(
				'allowed' => false,
				'code'    => 'wpmud_unknown_preset',
				'message' => __( '未找到指定的预设方案。', 'wp-multisite-dashboard' ),
			);
		}
		if ( empty( $presets[ $preset_id ]['unlocked'] ) ) {
			$account = $this->account_gate->get_wxd_account_status();
			return array(
				'allowed' => false,
				'code'    => $account['connected'] ? 'wpmud_edition_not_allowed' : 'wpmud_account_required',
				'message' => $account['connected']
					? __( '当前账号版本尚未开放该薇晓朵站群预设。', 'wp-multisite-dashboard' ) // wenpai-lint-disable-line copy-hard-bans -- Weixiaoduo commercial edition terminology (copy-rules-l0 §2)
					: __( '薇晓朵站群预设仅在连接薇晓朵账号后可选。', 'wp-multisite-dashboard' ), // wenpai-lint-disable-line copy-hard-bans -- Weixiaoduo commercial edition terminology (copy-rules-l0 §2)
			);
		}
		return array( 'allowed' => true, 'code' => 'ok', 'message' => '' );
	}

	/**
	 * Returns effective active preset ID (falls back to `standard` if commercial preset locked).
	 *
	 * @return string
	 */
	public function get_active_preset_id(): string {
		$stored = (string) Options::get( 'active_preset', 'standard' );
		$check  = $this->can_select_preset( $stored );
		return $check['allowed'] ? $stored : 'standard';
	}

	/**
	 * Returns ordered list of enabled widgets for `network` or `subsite`.
	 *
	 * @param string $scope `network` or `subsite`.
	 * @return array<int, array<string, mixed>>
	 */
	public function get_active_widgets( string $scope ): array {
		$scope      = 'subsite' === $scope ? 'subsite' : 'network';
		$all        = $this->get_widgets( $scope );
		$layout     = Options::get( 'widget_layout', array() );
		$custom_ids = is_array( $layout ) && isset( $layout[ $scope ] ) && is_array( $layout[ $scope ] ) ? $layout[ $scope ] : array();

		$out = array();
		if ( array() !== $custom_ids ) {
			foreach ( $custom_ids as $id ) {
				$key = (string) $id;
				if ( isset( $all[ $key ] ) ) {
					$out[] = $all[ $key ];
				}
			}
			// Explicit user or preset layout always wins; do not force-append unconfigured external widgets.
			if ( array() !== $out ) {
				return $out;
			}
		}

		$preset_id = $this->get_active_preset_id();
		$presets   = $this->get_presets();
		$key_name  = 'subsite' === $scope ? 'subsite_widgets' : 'network_widgets';
		$ids       = isset( $presets[ $preset_id ][ $key_name ] ) && is_array( $presets[ $preset_id ][ $key_name ] )
			? $presets[ $preset_id ][ $key_name ]
			: array_keys( $all );
		foreach ( $ids as $id ) {
			if ( isset( $all[ $id ] ) ) {
				$out[] = $all[ $id ];
			}
		}

		// Subsite scope may surface opt-in default_enabled external widgets within the Golden 6-card cap.
		// Network scope strictly follows preset curation so enabling all 7 suite plugins never overflows first screen.
		if ( 'subsite' === $scope && count( $out ) < self::GOLDEN_DEFAULT_MAX_CARDS ) {
			$seen = array_flip( array_column( $out, 'id' ) );
			foreach ( $all as $wid => $wdef ) {
				if ( count( $out ) >= self::GOLDEN_DEFAULT_MAX_CARDS ) {
					break;
				}
				if ( ! isset( $seen[ $wid ] ) && ! empty( $wdef['default_enabled'] ) && isset( $wdef['callback'] ) && is_callable( $wdef['callback'] ) ) {
					$out[]        = $wdef;
					$seen[ $wid ] = true;
				}
			}
		}

		return array_slice( $out, 0, self::GOLDEN_DEFAULT_MAX_CARDS );
	}

	/**
	 * Applies a preset and updates custom widget_layout to the preset defaults.
	 *
	 * @param string $preset_id Target preset ID.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function apply_preset( string $preset_id ) {
		$check = $this->can_select_preset( $preset_id );
		if ( ! $check['allowed'] ) {
			return new \WP_Error( $check['code'], $check['message'], array( 'status' => 403 ) );
		}
		$presets = $this->get_presets();
		$preset  = $presets[ $preset_id ];
		return Options::update(
			array(
				'active_preset' => $preset_id,
				'widget_layout' => array(
					'network' => array_values( (array) $preset['network_widgets'] ),
					'subsite' => array_values( (array) $preset['subsite_widgets'] ),
				),
			)
		);
	}
}
