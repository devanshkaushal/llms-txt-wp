<?php
/**
 * Plugin Name:       llms.txt and AI Crawler Policy
 * Plugin URI:        https://github.com/devanshkaushal/llms-txt-wp
 * Description:       Serves an automatically maintained /llms.txt and adds a clear AI-crawler policy to robots.txt. Works alongside Rank Math, Yoast and other SEO plugins.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Devansh Kaushal
 * Author URI:        https://devanshkaushal.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       llms-txt-wp
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const LTW_OPTION    = 'ltw_settings';
const LTW_TRANSIENT = 'ltw_llms_txt';

/** Settings with defaults. */
function ltw_settings() {
	$defaults = array(
		'mode'       => 'all',          // all | search | none
		'summary'    => '',             // blockquote line; falls back to the site tagline
		'details'    => '',             // optional paragraph under the summary
		'post_types' => array( 'page', 'post' ),
		'per_type'   => 30,
		'optional'   => '',             // extra links, one "Title | URL" per line
	);
	$saved = get_option( LTW_OPTION, array() );
	return wp_parse_args( is_array( $saved ) ? $saved : array(), $defaults );
}

/**
 * AI crawlers, grouped by what they do.
 * "search" bots fetch pages to answer a user's question right now and usually cite the source.
 * "training" bots collect pages for model training.
 */
function ltw_bots() {
	return apply_filters(
		'ltw_bots',
		array(
			'search'   => array( 'OAI-SearchBot', 'ChatGPT-User', 'PerplexityBot', 'Perplexity-User', 'Claude-SearchBot', 'Claude-User' ),
			'training' => array( 'GPTBot', 'ClaudeBot', 'Google-Extended', 'Applebot-Extended', 'CCBot', 'meta-externalagent' ),
		)
	);
}

/* ---------- robots.txt ---------- */

add_filter(
	'robots_txt',
	function ( $output, $public ) {
		if ( ! $public ) {
			return $output;
		}
		$mode = ltw_settings()['mode'];
		$bots = ltw_bots();
		$out  = "\n# AI crawlers (llms.txt and AI Crawler Policy plugin)\n";
		foreach ( $bots['search'] as $b ) {
			$out .= "User-agent: $b\n" . ( 'none' === $mode ? "Disallow: /\n\n" : "Allow: /\nDisallow: /wp-admin/\n\n" );
		}
		foreach ( $bots['training'] as $b ) {
			$out .= "User-agent: $b\n" . ( 'all' === $mode ? "Allow: /\nDisallow: /wp-admin/\n\n" : "Disallow: /\n\n" );
		}
		return rtrim( $output ) . "\n" . $out;
	},
	99,
	2
);

/* ---------- llms.txt ---------- */

/** One Markdown link line for a post. */
function ltw_line( $post ) {
	$desc = has_excerpt( $post ) ? get_the_excerpt( $post ) : wp_trim_words( wp_strip_all_tags( strip_shortcodes( $post->post_content ) ), 30, '…' );
	$desc = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( (string) $desc ) ) );
	$title = trim( wp_strip_all_tags( get_the_title( $post ) ) );
	return '- [' . ( '' !== $title ? $title : get_permalink( $post ) ) . '](' . get_permalink( $post ) . ')' . ( $desc ? ': ' . $desc : '' ) . "\n";
}

/** Build the llms.txt document (https://llmstxt.org). */
function ltw_build() {
	$s       = ltw_settings();
	$summary = $s['summary'] ? $s['summary'] : get_bloginfo( 'description' );
	$out     = '# ' . wp_strip_all_tags( get_bloginfo( 'name' ) ) . "\n\n";
	if ( $summary ) {
		$out .= '> ' . preg_replace( '/\s+/', ' ', wp_strip_all_tags( $summary ) ) . "\n\n";
	}
	if ( $s['details'] ) {
		$out .= trim( wp_strip_all_tags( $s['details'] ) ) . "\n\n";
	}
	foreach ( (array) $s['post_types'] as $type ) {
		$obj = get_post_type_object( $type );
		if ( ! $obj || ! $obj->public ) {
			continue;
		}
		$posts = get_posts(
			array(
				'post_type'      => $type,
				'post_status'    => 'publish',
				'posts_per_page' => max( 1, (int) $s['per_type'] ),
				'has_password'   => false,
				'orderby'        => 'page' === $type ? array( 'menu_order' => 'ASC', 'title' => 'ASC' ) : 'date',
				'order'          => 'page' === $type ? 'ASC' : 'DESC',
			)
		);
		$posts = array_filter(
			$posts,
			function ( $p ) {
				return ! apply_filters( 'ltw_exclude_post', false, $p );
			}
		);
		if ( ! $posts ) {
			continue;
		}
		$out .= '## ' . $obj->labels->name . "\n\n";
		foreach ( $posts as $p ) {
			$out .= ltw_line( $p );
		}
		$out .= "\n";
	}
	$extra = array_filter( array_map( 'trim', explode( "\n", (string) $s['optional'] ) ) );
	if ( $extra ) {
		$out .= "## Optional\n\n";
		foreach ( $extra as $row ) {
			$parts = array_map( 'trim', explode( '|', $row, 2 ) );
			if ( 2 === count( $parts ) && preg_match( '#^https?://[^\s/]+\.[^\s/]+#i', $parts[1] ) ) {
				$out .= '- [' . $parts[0] . '](' . esc_url_raw( $parts[1] ) . ")\n";
			}
		}
	}
	return apply_filters( 'ltw_llms_txt', rtrim( $out ) . "\n" );
}

/** Cached llms.txt. */
function ltw_llms_txt() {
	$cached = get_transient( LTW_TRANSIENT );
	if ( false === $cached ) {
		$cached = ltw_build();
		set_transient( LTW_TRANSIENT, $cached, DAY_IN_SECONDS );
	}
	return $cached;
}

/* Clear the cache when content or settings change. */
add_action( 'save_post', function () { delete_transient( LTW_TRANSIENT ); } );
add_action( 'deleted_post', function () { delete_transient( LTW_TRANSIENT ); } );
add_action( 'update_option_' . LTW_OPTION, function () { delete_transient( LTW_TRANSIENT ); } );
add_action( 'update_option_blogname', function () { delete_transient( LTW_TRANSIENT ); } );
add_action( 'update_option_blogdescription', function () { delete_transient( LTW_TRANSIENT ); } );

/*
 * Serve /llms.txt. Runs late so another plugin that already serves the file (for example
 * Rank Math's llms.txt module) answers first.
 */
add_action(
	'parse_request',
	function () {
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		$path = (string) wp_parse_url( $uri, PHP_URL_PATH );
		$home = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		if ( rtrim( $home, '/' ) . '/llms.txt' !== $path || 'none' === ltw_settings()['mode'] ) {
			return;
		}
		status_header( 200 );
		header( 'Content-Type: text/plain; charset=utf-8' );
		header( 'X-Robots-Tag: noindex' );
		header( 'Cache-Control: public, max-age=3600' );
		echo ltw_llms_txt(); // phpcs:ignore WordPress.Security.EscapeOutput -- plain text built from titles and URLs.
		exit;
	},
	99
);

/* ---------- Settings page ---------- */

add_action(
	'admin_menu',
	function () {
		add_options_page( 'AI search', 'AI search', 'manage_options', 'llms-txt-wp', 'ltw_settings_page' );
	}
);

add_action(
	'admin_init',
	function () {
		register_setting(
			'ltw',
			LTW_OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => function ( $in ) {
					$in = is_array( $in ) ? $in : array();
					return array(
						'mode'       => in_array( $in['mode'] ?? '', array( 'all', 'search', 'none' ), true ) ? $in['mode'] : 'all',
						'summary'    => sanitize_text_field( $in['summary'] ?? '' ),
						'details'    => sanitize_textarea_field( $in['details'] ?? '' ),
						'post_types' => array_values( array_filter( array_map( 'sanitize_key', (array) ( $in['post_types'] ?? array() ) ), 'post_type_exists' ) ),
						'per_type'   => min( 200, max( 1, absint( $in['per_type'] ?? 30 ) ) ),
						'optional'   => sanitize_textarea_field( $in['optional'] ?? '' ),
					);
				},
			)
		);
	}
);

function ltw_settings_page() {
	$s     = ltw_settings();
	$types = get_post_types( array( 'public' => true ), 'objects' );
	unset( $types['attachment'] );
	?>
	<div class="wrap">
		<h1>AI search</h1>
		<p>Your <a href="<?php echo esc_url( home_url( '/llms.txt' ) ); ?>" target="_blank">llms.txt</a> updates itself when you publish. Check <a href="<?php echo esc_url( home_url( '/robots.txt' ) ); ?>" target="_blank">robots.txt</a> to see the crawler rules.</p>
		<form method="post" action="options.php">
			<?php settings_fields( 'ltw' ); ?>
			<table class="form-table" role="presentation">
				<tr><th scope="row">AI crawlers</th><td>
					<?php
					$modes = array(
						'all'    => 'Allow all AI crawlers (search and training)',
						'search' => 'Allow AI search crawlers only (block training)',
						'none'   => 'Block all AI crawlers and turn off llms.txt',
					);
					foreach ( $modes as $k => $label ) {
						printf( '<label><input type="radio" name="%s[mode]" value="%s" %s> %s</label><br>', esc_attr( LTW_OPTION ), esc_attr( $k ), checked( $s['mode'], $k, false ), esc_html( $label ) );
					}
					?>
					<p class="description">Search crawlers fetch pages to answer a question and usually link to you. Training crawlers collect pages for future models.</p>
				</td></tr>
				<tr><th scope="row"><label for="ltw-summary">Summary</label></th><td>
					<input id="ltw-summary" class="large-text" name="<?php echo esc_attr( LTW_OPTION ); ?>[summary]" value="<?php echo esc_attr( $s['summary'] ); ?>" placeholder="<?php echo esc_attr( get_bloginfo( 'description' ) ); ?>">
					<p class="description">One sentence that says who or what this site is about. Defaults to your tagline.</p>
				</td></tr>
				<tr><th scope="row"><label for="ltw-details">Details</label></th><td>
					<textarea id="ltw-details" class="large-text" rows="4" name="<?php echo esc_attr( LTW_OPTION ); ?>[details]"><?php echo esc_textarea( $s['details'] ); ?></textarea>
				</td></tr>
				<tr><th scope="row">Include</th><td>
					<?php foreach ( $types as $t ) : ?>
						<label><input type="checkbox" name="<?php echo esc_attr( LTW_OPTION ); ?>[post_types][]" value="<?php echo esc_attr( $t->name ); ?>" <?php checked( in_array( $t->name, (array) $s['post_types'], true ) ); ?>> <?php echo esc_html( $t->labels->name ); ?></label><br>
					<?php endforeach; ?>
					<label>Up to <input type="number" min="1" max="200" class="small-text" name="<?php echo esc_attr( LTW_OPTION ); ?>[per_type]" value="<?php echo esc_attr( $s['per_type'] ); ?>"> items of each</label>
				</td></tr>
				<tr><th scope="row"><label for="ltw-optional">Extra links</label></th><td>
					<textarea id="ltw-optional" class="large-text" rows="4" name="<?php echo esc_attr( LTW_OPTION ); ?>[optional]" placeholder="LinkedIn | https://www.linkedin.com/in/you"><?php echo esc_textarea( $s['optional'] ); ?></textarea>
					<p class="description">One per line, as <code>Title | URL</code>. Listed under "Optional".</p>
				</td></tr>
			</table>
			<?php submit_button(); ?>
		</form>
	</div>
	<?php
}

add_filter(
	'plugin_action_links_' . plugin_basename( __FILE__ ),
	function ( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'options-general.php?page=llms-txt-wp' ) ) . '">Settings</a>' );
		return $links;
	}
);
