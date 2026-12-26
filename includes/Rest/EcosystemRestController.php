<?php
/**
 * Secondary REST API controller for network todos and WenPai Ecosystem Services governance.
 *
 * Extracted from RestController to keep every PHP file comfortably below 400 lines.
 *
 * @package WPMU_Dashboard\Rest
 * @since   2.0.0
 */

namespace WPMU_Dashboard\Rest;

use WPMU_Dashboard\Core\Options;
use WPMU_Dashboard\Ecosystem\EcosystemServices;

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPMUD_UNIT_TEST' ) ) {
	exit;
}

/**
 * Registers `/wpmud/v1/todos` and `/wpmud/v1/ecosystem/*` endpoints.
 */
final class EcosystemRestController {

	public function register_hooks(): void {
		if ( function_exists( 'add_action' ) ) {
			add_action( 'rest_api_init', array( $this, 'register_routes' ) );
		}
	}

	public function register_routes(): void {
		if ( ! function_exists( 'register_rest_route' ) ) {
			return;
		}
		$routes = array(
			array( '/todos', 'POST', 'handle_todos', 'can_manage_network_options' ),
			array( '/ecosystem/services', 'GET', 'handle_get_services', 'can_manage_network_options' ),
			array( '/ecosystem/services', 'POST', 'handle_save_services', 'can_manage_network_options' ),
			array( '/ecosystem/allowlist', 'GET', 'handle_allowlist', 'can_manage_network_options' ),
		);
		foreach ( $routes as $r ) {
			register_rest_route(
				RestController::REST_NAMESPACE,
				$r[0],
				array(
					'methods'             => $r[1],
					'callback'            => array( $this, $r[2] ),
					'permission_callback' => array( $this, $r[3] ),
				)
			);
		}
	}

	/** @return bool|\WP_Error */
	public function can_manage_network_options() {
		if ( ! function_exists( 'is_user_logged_in' ) || ! is_user_logged_in() ) {
			return new \WP_Error( 'wpmud_unauthorized', __( '需要登录后访问。', 'wp-multisite-dashboard' ), array( 'status' => 401 ) );
		}
		if ( function_exists( 'is_super_admin' ) && is_super_admin() && function_exists( 'current_user_can' ) && current_user_can( 'manage_network_options' ) ) {
			return true;
		}
		return new \WP_Error( 'wpmud_forbidden', __( '需要网络设置管理权限。', 'wp-multisite-dashboard' ), array( 'status' => 403 ) );
	}

	/**
	 * Adds, toggles, or deletes bounded network admin checklist items.
	 *
	 * @param mixed $request REST request or array.
	 * @return array<string, mixed>
	 */
	public function handle_todos( $request ): array {
		$op    = strtolower( trim( $this->param_string( $request, 'op' ) ) );
		$todos = Options::get( 'network_todos', array() );
		$todos = is_array( $todos ) ? $todos : array();

		if ( 'add' === $op ) {
			$text = trim( $this->param_string( $request, 'text' ) );
			if ( '' !== $text ) {
				array_unshift(
					$todos,
					array(
						'id'   => 'td_' . substr( md5( $text . microtime( true ) ), 0, 10 ),
						'text' => $text,
						'done' => false,
					)
				);
			}
		} elseif ( 'toggle' === $op ) {
			$tid  = trim( $this->param_string( $request, 'id' ) );
			$done = (bool) $this->param_raw( $request, 'done', false );
			foreach ( $todos as &$item ) {
				if ( (string) ( $item['id'] ?? '' ) === $tid ) {
					$item['done'] = $done;
				}
			}
			unset( $item );
		} elseif ( 'delete' === $op ) {
			$tid   = trim( $this->param_string( $request, 'id' ) );
			$todos = array_values(
				array_filter(
					$todos,
					static function ( $item ) use ( $tid ): bool {
						return is_array( $item ) && (string) ( $item['id'] ?? '' ) !== $tid;
					}
				)
			);
		}

		$updated = Options::update( array( 'network_todos' => array_slice( $todos, 0, 20 ) ) );
		return array(
			'ok'    => true,
			'todos' => $updated['network_todos'] ?? array(),
		);
	}

	/** @return array<string, mixed> */
	public function handle_get_services(): array {
		return array(
			'preset'         => (string) Options::get( 'ecosystem_preset', EcosystemServices::PRESET_FULL ),
			'offline_forced' => EcosystemServices::is_offline_mode_forced(),
			'services'       => array_values( EcosystemServices::resolve_all() ),
			'allowlist'      => EcosystemServices::get_allowlist(),
		);
	}

	/**
	 * Applies an ecosystem preset or individual toggles.
	 *
	 * @param mixed $request REST request or array.
	 * @return array<string, mixed>
	 */
	public function handle_save_services( $request ): array {
		$preset = trim( $this->param_string( $request, 'preset' ) );
		if ( in_array( $preset, array( EcosystemServices::PRESET_OFFLINE, EcosystemServices::PRESET_OPENSOURCE, EcosystemServices::PRESET_FULL ), true ) ) {
			EcosystemServices::apply_preset( $preset );
		}
		$raw_map = $this->param_raw( $request, 'services' );
		if ( is_array( $raw_map ) ) {
			foreach ( $raw_map as $sid => $on ) {
				$clean_id = (string) preg_replace( '/[^a-z0-9_-]/', '', strtolower( trim( (string) $sid ) ) );
				if ( '' !== $clean_id ) {
					EcosystemServices::set_service_enabled( $clean_id, (bool) $on );
				}
			}
		}
		return $this->handle_get_services();
	}

	/**
	 * Exports active outbound firewall allowlist (`txt` or `json`).
	 *
	 * @param mixed $request REST request or array.
	 * @return array<string, mixed>
	 */
	public function handle_allowlist( $request ): array {
		$format = strtolower( trim( $this->param_string( $request, 'format', 'json' ) ) );
		return array(
			'format'    => 'txt' === $format ? 'txt' : 'json',
			'text'      => EcosystemServices::format_allowlist_text(),
			'allowlist' => EcosystemServices::get_allowlist(),
		);
	}

	/**
	 * @param mixed  $request REST request or array.
	 * @param string $key     Parameter name.
	 * @param mixed  $default Fallback value.
	 * @return mixed
	 */
	private function param_raw( $request, string $key, $default = null ) {
		if ( is_object( $request ) && method_exists( $request, 'get_param' ) ) {
			$val = $request->get_param( $key );
			return null !== $val ? $val : $default;
		}
		if ( is_array( $request ) && array_key_exists( $key, $request ) ) {
			return $request[ $key ];
		}
		return $default;
	}

	private function param_string( $request, string $key, string $default = '' ): string {
		$val = $this->param_raw( $request, $key, $default );
		return is_scalar( $val ) ? (string) $val : $default;
	}
}
