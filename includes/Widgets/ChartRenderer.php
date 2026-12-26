<?php
/**
 * Pure geometric SVG chart and hairline micro-visualization renderers.
 *
 * Zero external charting libraries, zero hand-drawn illustrative SVGs, zero inline styles
 * on container elements. Generates crisp, responsive vector visuals matching the approved
 * native-inherited WordPress 7.x + WooCommerce aesthetic.
 *
 * @package WPMU_Dashboard\Widgets
 * @since   2.0.0
 */

namespace WPMU_Dashboard\Widgets;

use WPMU_Dashboard\Icons\GutenbergIcons;

if ( ! defined( 'ABSPATH' ) && ! defined( 'WPMUD_UNIT_TEST' ) ) {
	exit;
}

/**
 * Stateless pure-SVG geometric chart builder.
 */
final class ChartRenderer {

	/**
	 * Renders a smooth Catmull-Rom cubic-bezier SVG spline with gradient area and faint bars.
	 *
	 * @param array<int, float|int> $values Primary series values (minimum 2 points).
	 * @param array<int, string>    $labels X-axis labels matching `$values`.
	 * @param array<int, float|int> $bars   Optional secondary faint bar values.
	 * @param string                $unit   Display unit suffix for hover tooltip.
	 * @param string                $id     Unique gradient ID suffix.
	 * @return string Escaped safe SVG HTML markup.
	 */
	public static function render_smooth_spline(
		array $values,
		array $labels,
		array $bars = array(),
		string $unit = '',
		string $id = 'main'
	): string {
		$count = count( $values );
		if ( $count < 2 ) {
			return '<div class="wpmud-empty-chart">' . esc_html__( '还没有足够的趋势采样数据，快照刷新后将自动绘制。', 'wp-multisite-dashboard' ) . '</div>';
		}

		$w       = 560.0;
		$h       = 176.0;
		$pad_l   = 22.0;
		$pad_r   = 22.0;
		$pad_t   = 18.0;
		$pad_b   = 26.0;
		$plot_w  = $w - $pad_l - $pad_r;
		$plot_h  = $h - $pad_t - $pad_b;
		$max_raw = (float) max( $values );
		$min_raw = (float) min( $values );
		$is_flat = ( $max_raw === $min_raw );
		$max_val = max( 1.0, $max_raw );
		$min_val = min( 0.0, $min_raw );
		$range   = max( 1.0, $max_val - $min_val );
		$grad_id = 'wpmud-grad-' . preg_replace( '/[^a-z0-9_-]/i', '', $id );

		$points = array();
		for ( $i = 0; $i < $count; $i++ ) {
			$x        = $pad_l + ( $plot_w * $i / ( $count - 1 ) );
			$norm     = $is_flat ? ( $max_raw > 0 ? 0.62 : 0.08 ) : ( ( (float) $values[ $i ] - $min_val ) / $range );
			$y        = $pad_t + $plot_h - ( $norm * ( $plot_h - 14.0 ) );
			$points[] = array(
				'x'     => round( $x, 1 ),
				'y'     => round( $y, 1 ),
				'val'   => $values[ $i ],
				'label' => isset( $labels[ $i ] ) ? (string) $labels[ $i ] : (string) ( $i + 1 ),
			);
		}

		$line_d = self::catmull_rom_path( $points );
		$last   = $points[ $count - 1 ];
		$first  = $points[0];
		$base_y = round( $pad_t + $plot_h, 1 );
		$area_d = $line_d . ' L ' . $last['x'] . ' ' . $base_y . ' L ' . $first['x'] . ' ' . $base_y . ' Z';

		$svg  = '<div class="wpmud-spline-wrap" data-wpmud-chart="spline" data-unit="' . esc_attr( $unit ) . '">';
		$svg .= '<svg class="wpmud-spline-svg" viewBox="0 0 560 176" role="img" aria-label="' . esc_attr__( '活跃趋势折线图', 'wp-multisite-dashboard' ) . '">';
		$svg .= '<defs><linearGradient id="' . esc_attr( $grad_id ) . '" x1="0" y1="0" x2="0" y2="1">';
		$svg .= '<stop offset="0%" class="wpmud-grad-top" />';
		$svg .= '<stop offset="100%" class="wpmud-grad-bottom" />';
		$svg .= '</linearGradient></defs>';

		// Whisper horizontal gridlines.
		foreach ( array( 0.0, 0.33, 0.66, 1.0 ) as $ratio ) {
			$gy   = round( $pad_t + ( $plot_h * $ratio ), 1 );
			$svg .= '<line class="wpmud-gridline" x1="' . $pad_l . '" y1="' . $gy . '" x2="' . ( $w - $pad_r ) . '" y2="' . $gy . '" />';
		}

		// Optional faint secondary bars.
		if ( count( $bars ) === $count ) {
			$bar_max = max( 1.0, (float) max( $bars ) );
			$bar_w   = max( 4.0, min( 14.0, ( $plot_w / $count ) * 0.28 ) );
			for ( $i = 0; $i < $count; $i++ ) {
				$bh   = max( 2.0, ( (float) $bars[ $i ] / $bar_max ) * ( $plot_h * 0.55 ) );
				$bx   = round( $points[ $i ]['x'] - ( $bar_w / 2.0 ), 1 );
				$by   = round( $base_y - $bh, 1 );
				$svg .= '<rect class="wpmud-bar-ghost" x="' . $bx . '" y="' . $by . '" width="' . round( $bar_w, 1 ) . '" height="' . round( $bh, 1 ) . '" rx="2" />';
			}
		}

		$svg .= '<path class="wpmud-spline-area" fill="url(#' . esc_attr( $grad_id ) . ')" d="' . esc_attr( $area_d ) . '" />';
		$svg .= '<path class="wpmud-spline-line" d="' . esc_attr( $line_d ) . '" />';
		$svg .= '<line class="wpmud-crosshair" x1="0" y1="' . $pad_t . '" x2="0" y2="' . $base_y . '" hidden />';
		$svg .= '<circle class="wpmud-end-halo" cx="' . $last['x'] . '" cy="' . $last['y'] . '" r="6" />';
		$svg .= '<circle class="wpmud-end-dot" cx="' . $last['x'] . '" cy="' . $last['y'] . '" r="3" />';

		// Interactive invisible hit columns + X labels.
		$step_w = $plot_w / max( 1, $count - 1 );
		foreach ( $points as $idx => $pt ) {
			$hx   = round( max( 0.0, $pt['x'] - ( $step_w / 2.0 ) ), 1 );
			$svg .= '<rect class="wpmud-hit-col" x="' . $hx . '" y="' . $pad_t . '" width="' . round( $step_w, 1 ) . '" height="' . $plot_h . '"';
			$svg .= ' data-label="' . esc_attr( $pt['label'] ) . '" data-value="' . esc_attr( (string) $pt['val'] ) . '"';
			$svg .= ' data-x="' . esc_attr( (string) $pt['x'] ) . '" data-y="' . esc_attr( (string) $pt['y'] ) . '" />';
			if ( 0 === $idx || $count - 1 === $idx || 0 === $idx % max( 1, (int) floor( $count / 6 ) ) ) {
				$svg .= '<text class="wpmud-axis-label" x="' . $pt['x'] . '" y="' . ( $h - 6 ) . '" text-anchor="middle">' . esc_html( $pt['label'] ) . '</text>';
			}
		}

		$svg .= '</svg>';
		$svg .= '<div class="wpmud-chart-tooltip" hidden aria-live="polite"></div>';
		$svg .= '</div>';
		return $svg;
	}

	/**
	 * Renders up to 24 slender vertical rounded pulse ticks representing individual sites.
	 *
	 * @param array<int, array<string, mixed>> $sites Bounded list of sites (max 24).
	 * @return string Safe HTML markup.
	 */
	public static function render_pulse_strip( array $sites ): string {
		$slice = array_slice( $sites, 0, 24 );
		if ( array() === $slice ) {
			return '<div class="wpmud-pulse-empty">' . esc_html__( '还没有站点脉搏样本', 'wp-multisite-dashboard' ) . '</div>';
		}

		$html = '<div class="wpmud-pulse-strip" role="list" aria-label="' . esc_attr__( '站点运行状态', 'wp-multisite-dashboard' ) . '">';
		foreach ( $slice as $site ) {
			$bid    = (int) ( $site['blog_id'] ?? 0 );
			$name   = (string) ( $site['title'] ?? $site['name'] ?? ( '#' . $bid ) );
			$status = (string) ( $site['status'] ?? 'active' );
			$state  = 'ok';
			if ( 'spam' === $status || 'deleted' === $status ) {
				$state = 'bad';
			} elseif ( 'archived' === $status || ! empty( $site['anomalies'] ) || ! empty( $site['has_anomaly'] ) ) {
				$state = 'warn';
			}
			$title = sprintf( '%s (%s)', $name, self::status_label( $status ) );
			$html .= '<button type="button" class="wpmud-pulse-tick is-' . esc_attr( $state ) . '" role="listitem"';
			$html .= ' data-wpmud-inspect="' . esc_attr( (string) $bid ) . '"';
			$html .= ' title="' . esc_attr( $title ) . '" aria-label="' . esc_attr( $title ) . '"></button>';
		}
		$html .= '</div>';
		return $html;
	}

	/**
	 * Renders a breathing segmented ring chart (`stroke-linecap="round"`) with legend.
	 *
	 * @param array<int, array{label: string, count: int, tone: string}> $segments Ring segments.
	 * @param int                                                        $total    Center numeric total.
	 * @param string                                                     $caption  Small center label.
	 * @return string Safe HTML markup.
	 */
	public static function render_segmented_ring( array $segments, int $total, string $caption ): string {
		$r      = 46.0;
		$circ   = 2.0 * M_PI * $r;
		$sum    = max( 1, $total );
		$gap    = 6.0;
		$offset = 0.0;

		$html  = '<div class="wpmud-ring-layout">';
		$html .= '<div class="wpmud-ring-figure">';
		$html .= '<svg class="wpmud-ring-svg" viewBox="0 0 120 120" role="img" aria-label="' . esc_attr( $caption ) . '">';
		$html .= '<circle class="wpmud-ring-track" cx="60" cy="60" r="46" />';

		if ( $total > 0 ) {
			foreach ( $segments as $seg ) {
				$cnt = (int) ( $seg['count'] ?? 0 );
				if ( $cnt <= 0 ) {
					continue;
				}
				$share = $cnt / $sum;
				$len   = max( 2.0, ( $circ * $share ) - $gap );
				$tone  = preg_replace( '/[^a-z0-9_-]/', '', (string) ( $seg['tone'] ?? 'ok' ) );
				$dash  = round( $len, 1 ) . ' ' . round( $circ, 1 );
				$html .= '<circle class="wpmud-ring-seg is-' . esc_attr( (string) $tone ) . '" cx="60" cy="60" r="46"';
				$html .= ' stroke-dasharray="' . esc_attr( $dash ) . '" stroke-dashoffset="' . esc_attr( (string) round( -$offset, 1 ) ) . '" />';
				$offset += $circ * $share;
			}
		}

		$html .= '</svg>';
		$html .= '<div class="wpmud-ring-center">';
		$html .= '<span class="wpmud-ring-num' . ( 0 === $total ? ' is-zero' : '' ) . '">' . esc_html( (string) $total ) . '</span>';
		$html .= '<span class="wpmud-ring-cap">' . esc_html( $caption ) . '</span>';
		$html .= '</div></div>';

		$icon_map = array(
			'ok'   => 'published',
			'warn' => 'archive',
			'bad'  => 'error',
		);
		$html .= '<ul class="wpmud-ring-legend">';
		foreach ( $segments as $seg ) {
			$cnt      = (int) ( $seg['count'] ?? 0 );
			$tone     = preg_replace( '/[^a-z0-9_-]/', '', (string) ( $seg['tone'] ?? 'ok' ) );
			$pct      = $total > 0 ? round( ( $cnt / $total ) * 100 ) : 0;
			$ico_name = $icon_map[ $tone ] ?? 'info';
			$html    .= '<li class="wpmud-ring-legend-row">';
			$html    .= GutenbergIcons::svg( $ico_name, 18, 'wpmud-tone-ico is-' . (string) $tone );
			$html    .= '<span class="wpmud-ring-legend-label">' . esc_html( (string) ( $seg['label'] ?? '' ) ) . '</span>';
			$html    .= '<span class="wpmud-ring-legend-val">' . esc_html( (string) $cnt ) . '</span>';
			$html    .= '<span class="wpmud-ring-legend-pct">' . esc_html( (string) $pct ) . '%</span>';
			$html    .= '</li>';
		}
		$html .= '</ul></div>';
		return $html;
	}

	/**
	 * Computes a smooth Catmull-Rom to cubic-bezier SVG path string.
	 *
	 * @param array<int, array{x: float, y: float}> $pts Points array.
	 * @return string
	 */
	private static function catmull_rom_path( array $pts ): string {
		$n = count( $pts );
		if ( 0 === $n ) {
			return '';
		}
		$d = 'M ' . $pts[0]['x'] . ' ' . $pts[0]['y'];
		for ( $i = 0; $i < $n - 1; $i++ ) {
			$p0  = $pts[ max( 0, $i - 1 ) ];
			$p1  = $pts[ $i ];
			$p2  = $pts[ $i + 1 ];
			$p3  = $pts[ min( $n - 1, $i + 2 ) ];
			$cp1x = round( $p1['x'] + ( $p2['x'] - $p0['x'] ) / 6.0, 1 );
			$cp1y = round( $p1['y'] + ( $p2['y'] - $p0['y'] ) / 6.0, 1 );
			$cp2x = round( $p2['x'] - ( $p3['x'] - $p1['x'] ) / 6.0, 1 );
			$cp2y = round( $p2['y'] - ( $p3['y'] - $p1['y'] ) / 6.0, 1 );
			$d   .= " C {$cp1x} {$cp1y}, {$cp2x} {$cp2y}, {$p2['x']} {$p2['y']}";
		}
		return $d;
	}

	/**
	 * Returns localized human-readable site status label.
	 *
	 * @param string $status Site status key.
	 * @return string
	 */
	public static function status_label( string $status ): string {
		$map = array(
			'active'   => __( '正常运行', 'wp-multisite-dashboard' ),
			'public'   => __( '正常运行', 'wp-multisite-dashboard' ),
			'archived' => __( '已归档', 'wp-multisite-dashboard' ),
			'spam'     => __( '已标记垃圾', 'wp-multisite-dashboard' ),
			'deleted'  => __( '待删除', 'wp-multisite-dashboard' ),
		);
		return $map[ $status ] ?? __( '正常', 'wp-multisite-dashboard' );
	}
}
