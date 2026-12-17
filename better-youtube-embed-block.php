<?php
/**
 * Plugin Name:       Embed YouTube Block
 * Description:       Embed YouTube Block - Fast Loading Videos, Shorts & Playlists
 * Requires at least: 6.9
 * Requires PHP:      8.0
 * Version:           1.1.8
 * Author:            Phi Phan
 * Author URI:        https://boldblocks.net
 * Plugin URI:        https://boldblocks.net?utm_source=BYEB&utm_campaign=visit+site&utm_medium=link&utm_content=Plugin+URI
 * License:           GPL-3.0
 *
 * @package BoldBlocks
 * @copyright Copyright(c) 2022, Phi Phan
 */

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

/**
 * Registers the block using the metadata loaded from the `block.json` file.
 * Behind the scenes, it registers also all assets so they can be enqueued
 * through the block editor in the corresponding context.
 *
 * @see https://developer.wordpress.org/reference/functions/register_block_type/
 */
function better_youtube_embed_block_init() {
	register_block_type(
		__DIR__ . '/build',
		[
			'render_callback' => 'better_youtube_embed_block_render_callback',
		]
	);
}
add_action( 'init', 'better_youtube_embed_block_init' );

/**
 * Renders the block on the server.
 *
 * @param array    $attributes     Block attributes.
 * @param string   $content        Saved block content.
 * @param WP_Block $block_instance Block instance.
 * @return string
 */
function better_youtube_embed_block_render_callback( $attributes, $content, $block_instance ) {
	$url = better_youtube_embed_block_resolve_attribute( 'url', $attributes, $block_instance );

	// Without a current URL there is nothing to render: keep the saved markup
	// so the authored block stays visible.
	if ( is_null( $url ) ) {
		return $content;
	}

	$caption = better_youtube_embed_block_resolve_attribute( 'caption', $attributes, $block_instance );
	if ( is_null( $caption ) ) {
		$caption = isset( $attributes['caption'] ) && is_string( $attributes['caption'] )
			? $attributes['caption']
			: better_youtube_embed_block_get_saved_caption( $content );
	}

	$wrapper      = better_youtube_embed_block_get_wrapper_attributes( $block_instance );
	$wrapper_args = [
		'class' => $wrapper['class'],
		'style' => better_youtube_embed_block_get_wrapper_style_string( $wrapper['style'] ),
	];

	return better_youtube_embed_block_render_block(
		array_merge(
			$attributes,
			[
				'url'                => $url,
				'caption'            => $caption,
				// Every caption source reaching the callback is rich text.
				'caption_kses'       => true,
				'wrapper_attributes' => $wrapper_args,
				// Core applies the render filters once for this block, so the
				// markup built here must not run through them a second time.
				'render_filters'     => false,
			]
		)
	);
}

/**
 * Resolves the value the current render should use for a bindable attribute.
 *
 * WordPress runs `process_block_bindings()` before calling a dynamic block's
 * render callback and merges every non-null bound value into `$attributes`.
 * Reading the attribute first therefore reuses the value core already computed:
 * a non-empty value renders as-is, and an empty or whitespace-only value under
 * an existing key is core's computation of "no current value" — the saved
 * markup is kept and the source is not asked again. The source is consulted
 * only when the attribute key is absent, which means either its binding
 * resolved to null or the callback runs outside core's render flow. A non-empty
 * saved attribute therefore wins over a binding on direct calls; core's own
 * render flow wins the other way around, because it merges the bound value
 * before this runs.
 *
 * @param string        $attribute_name Attribute name.
 * @param array         $attributes     Block attributes, including core's computed values.
 * @param WP_Block|null $block_instance Block instance.
 * @return string|null The value to render, or null when there is no value.
 */
function better_youtube_embed_block_resolve_attribute( $attribute_name, $attributes, $block_instance ) {
	$value = $attributes[ $attribute_name ] ?? null;

	if ( is_string( $value ) && '' !== trim( $value ) ) {
		return $value;
	}

	if ( ! better_youtube_embed_block_has_binding( $attribute_name, $attributes ) ) {
		return null;
	}

	// Core already computed this attribute for the current render; an empty
	// value is its "no current value" answer. Asking the source again would
	// double the get_value() calls for this render.
	if ( array_key_exists( $attribute_name, $attributes ) ) {
		return null;
	}

	$bound = better_youtube_embed_block_get_binding_value( $attribute_name, $attributes, $block_instance );

	return is_scalar( $bound ) && '' !== trim( (string) $bound ) ? (string) $bound : null;
}

/**
 * Checks whether an attribute has a block binding.
 *
 * @param string $attribute_name Attribute name.
 * @param array  $attributes     Block attributes.
 * @return bool
 */
function better_youtube_embed_block_has_binding( $attribute_name, $attributes ) {
	$binding = $attributes['metadata']['bindings'][ $attribute_name ] ?? [];

	return is_array( $binding ) && ! empty( $binding['source'] ) && is_string( $binding['source'] );
}

/**
 * Reads the figcaption inner HTML from serialized block content.
 *
 * The returned markup is sanitized by the caption allowlist before output.
 *
 * @param string $content Saved block content.
 * @return string
 */
function better_youtube_embed_block_get_saved_caption( $content ) {
	if ( ! is_string( $content ) || '' === $content ) {
		return '';
	}

	if ( preg_match( '/<figcaption\b[^>]*>(.*?)<\/figcaption>/is', $content, $matches ) ) {
		return $matches[1];
	}

	return '';
}

/**
 * Builds the wrapper attributes the editor saves for the block supports.
 *
 * The `align` and `spacing.margin` supports are serialized into the saved
 * markup by `useBlockProps.save()`. The server rendered markup has to carry the
 * very same classes and inline style, otherwise the editor and the front end
 * drift apart.
 *
 * @param WP_Block|null $block_instance The block being rendered.
 * @return array {
 *     @type string[] $class Block wrapper class names, without the block class.
 *     @type array    $style Inline style declarations keyed by CSS property.
 * }
 */
function better_youtube_embed_block_get_wrapper_attributes( $block_instance ) {
	$wrapper = [
		'class' => [],
		'style' => [],
	];

	if ( ! $block_instance instanceof WP_Block ) {
		return $wrapper;
	}

	$attributes = $block_instance->attributes;
	$alignment  = better_youtube_embed_block_get_alignment_wrapper( $attributes['align'] ?? '' );
	$custom     = better_youtube_embed_block_get_custom_wrapper_classes( $attributes['className'] ?? '' );
	$style      = $attributes['style'] ?? [];
	$margin     = is_array( $style ) ? ( $style['spacing']['margin'] ?? [] ) : [];

	$wrapper['class'] = array_merge( $alignment['class'], $custom );
	$wrapper['style'] = array_merge(
		$alignment['style'],
		better_youtube_embed_block_get_wrapper_margin_styles( $margin )
	);
	$wrapper['class'] = array_values( array_unique( $wrapper['class'] ) );

	return $wrapper;
}

/**
 * Builds the class generated by the alignment support.
 *
 * Alignment is class-based and does not add inline styles.
 *
 * @param mixed $align Alignment attribute.
 * @return array {
 *     @type string[] $class Alignment class names.
 *     @type array    $style Alignment style declarations.
 * }
 */
function better_youtube_embed_block_get_alignment_wrapper( $align ) {
	$empty = [
		'class' => [],
		'style' => [],
	];

	if ( ! is_string( $align ) || '' === trim( $align ) ) {
		return $empty;
	}

	$align = sanitize_html_class( trim( $align ) );
	if ( ! $align ) {
		return $empty;
	}

	return [
		'class' => [ 'align' . $align ],
		'style' => [],
	];
}

/**
 * Sanitizes custom wrapper class names.
 *
 * @param mixed $class_name Custom class attribute.
 * @return string[] Sanitized class names.
 */
function better_youtube_embed_block_get_custom_wrapper_classes( $class_name ) {
	if ( ! is_string( $class_name ) || '' === trim( $class_name ) ) {
		return [];
	}

	$classes = [];
	$parts   = preg_split( '/\s+/', trim( $class_name ) );
	if ( ! is_array( $parts ) ) {
		$parts = [];
	}
	foreach ( $parts as $custom_class ) {
		$custom_class = sanitize_html_class( $custom_class );
		if ( $custom_class ) {
			$classes[] = $custom_class;
		}
	}

	return $classes;
}

/**
 * Converts block support margin values into inline style declarations.
 *
 * @param mixed $margin Margin attribute.
 * @return array Inline style declarations keyed by CSS property.
 */
function better_youtube_embed_block_get_wrapper_margin_styles( $margin ) {
	if ( ! is_array( $margin ) ) {
		return [];
	}

	$styles = [];
	foreach ( [ 'top', 'right', 'bottom', 'left' ] as $side ) {
		$value = $margin[ $side ] ?? '';
		if ( ! is_string( $value ) || '' === $value ) {
			continue;
		}

		$css_value = better_youtube_embed_block_to_css_value( $value );
		if ( ! better_youtube_embed_block_is_safe_spacing_value( $css_value ) ) {
			continue;
		}

		$styles[ "margin-{$side}" ] = $css_value;
	}

	return $styles;
}

/**
 * Checks whether a spacing value is safe to place in an inline style.
 *
 * @param mixed $value CSS spacing value.
 * @return bool
 */
function better_youtube_embed_block_is_safe_spacing_value( $value ) {
	if ( ! is_string( $value ) ) {
		return false;
	}

	$value = trim( $value );
	if ( '' === $value || strlen( $value ) > 200 || ! preg_match( '/\A[A-Za-z0-9_.,%+\-()\x20\x09]+\z/', $value ) ) {
		return false;
	}

	return better_youtube_embed_block_has_balanced_css_parentheses( $value )
		&& better_youtube_embed_block_has_safe_css_functions( $value );
}

/**
 * Checks whether CSS function parentheses are balanced.
 *
 * @param string $value CSS value.
 * @return bool
 */
function better_youtube_embed_block_has_balanced_css_parentheses( $value ) {
	$depth = 0;
	foreach ( str_split( $value ) as $character ) {
		if ( '(' === $character ) {
			++$depth;
		} elseif ( ')' === $character ) {
			--$depth;
			if ( $depth < 0 ) {
				return false;
			}
		}
	}

	return 0 === $depth;
}

/**
 * Checks whether a CSS value only uses supported functions.
 *
 * @param string $value CSS value.
 * @return bool
 */
function better_youtube_embed_block_has_safe_css_functions( $value ) {
	if ( ! preg_match_all( '/\b([A-Za-z][A-Za-z0-9_-]*)\s*\(/', $value, $matches ) ) {
		return true;
	}

	$allowed_functions = [ 'calc', 'clamp', 'max', 'min', 'var' ];
	foreach ( $matches[1] as $function_name ) {
		if ( ! in_array( strtolower( $function_name ), $allowed_functions, true ) ) {
			return false;
		}
	}

	return true;
}

/**
 * Resolves a block support preset reference into a CSS value.
 *
 * @param string $value Raw attribute value, e.g. `var:preset|spacing|50`.
 * @return string
 */
function better_youtube_embed_block_to_css_value( $value ) {
	$parts = explode( '|', (string) $value, 3 );
	if ( 'var:preset' !== ( $parts[0] ?? '' ) || ! isset( $parts[1], $parts[2] ) || '' === $parts[1] || '' === $parts[2] ) {
		return (string) $value;
	}

	return 'var(--wp--preset--' . str_replace( '|', '--', $parts[1] ) . '--' . $parts[2] . ')';
}

/**
 * Serializes wrapper style declarations for an HTML style attribute.
 *
 * @param array $styles Style declarations keyed by CSS property.
 * @return string Serialized style declarations.
 */
function better_youtube_embed_block_get_wrapper_style_string( $styles ) {
	if ( ! is_array( $styles ) ) {
		return '';
	}

	$declarations = [];
	foreach ( $styles as $property => $value ) {
		$declarations[] = $property . ':' . $value . ';';
	}

	return implode( '', $declarations );
}

/**
 * Adds classes and an inline style attribute to the block wrapper.
 *
 * @param string $html The rendered block markup.
 * @param array  $wrapper Wrapper attributes.
 * @type string[] $wrapper['class'] Block wrapper class names.
 * @type string   $wrapper['style'] Inline style declarations.
 * @return string
 */
function better_youtube_embed_block_apply_wrapper_attributes( $html, $wrapper ) {
	if ( ! is_string( $html ) || '' === $html || ! is_array( $wrapper ) || ! $wrapper ) {
		return $html;
	}

	$classes = array_filter( (array) ( $wrapper['class'] ?? [] ), 'is_string' );
	$style   = (string) ( $wrapper['style'] ?? '' );

	if ( ! $classes && '' === $style ) {
		return $html;
	}

	$processor = new WP_HTML_Tag_Processor( $html );
	if ( ! $processor->next_tag( 'figure' ) ) {
		return $html;
	}

	foreach ( $classes as $class_name ) {
		$processor->add_class( $class_name );
	}

	if ( '' !== $style ) {
		$existing = rtrim( (string) $processor->get_attribute( 'style' ) );
		if ( '' !== $existing && ! str_ends_with( $existing, ';' ) ) {
			$existing .= ';';
		}

		$processor->set_attribute( 'style', $existing . $style );
	}

	return $processor->get_updated_html();
}

/**
 * Checks whether a value is a valid YouTube video ID.
 *
 * @param mixed $video_id Candidate video ID.
 * @return bool
 */
function better_youtube_embed_block_is_valid_video_id( $video_id ) {
	return is_string( $video_id ) && 1 === preg_match( '/\A[A-Za-z0-9_-]{11}\z/', $video_id );
}

/**
 * Extracts the video ID from a watch URL query string.
 *
 * @param mixed $query URL query string.
 * @return string The video ID, or an empty string when none was found.
 */
function better_youtube_embed_block_get_query_video_id( $query ) {
	if ( ! is_string( $query ) || '' === $query ) {
		return '';
	}

	$video_id = '';
	$found    = false;
	foreach ( explode( '&', $query ) as $pair ) {
		$parts = explode( '=', $pair, 2 );
		$key   = urldecode( $parts[0] ?? '' );
		if ( 'v' !== strtolower( $key ) ) {
			continue;
		}

		if ( $found ) {
			return '';
		}

		$found    = true;
		$video_id = urldecode( $parts[1] ?? '' );
	}

	return better_youtube_embed_block_is_valid_video_id( $video_id ) ? $video_id : '';
}

/**
 * Extracts the video ID from a supported YouTube URL path.
 *
 * @param string $host URL host name.
 * @param array  $segments URL path segments.
 * @param string $query URL query string.
 * @return string The video ID, or an empty string when none was found.
 */
function better_youtube_embed_block_get_video_id_from_parts( $host, $segments, $query ) {
	$short_hosts = [ 'youtu.be', 'www.youtu.be' ];
	$video_hosts = [
		'youtube.com',
		'www.youtube.com',
		'm.youtube.com',
		'music.youtube.com',
		'youtube-nocookie.com',
		'www.youtube-nocookie.com',
	];

	if ( in_array( $host, $short_hosts, true ) ) {
		return 1 === count( $segments ) && better_youtube_embed_block_is_valid_video_id( $segments[0] ) ? $segments[0] : '';
	}

	if ( ! in_array( $host, $video_hosts, true ) ) {
		return '';
	}

	$route = strtolower( (string) ( $segments[0] ?? '' ) );
	if ( 'watch' === $route && 1 === count( $segments ) ) {
		return better_youtube_embed_block_get_query_video_id( $query );
	}

	if ( in_array( $route, [ 'embed', 'v', 'shorts', 'live' ], true ) && 2 === count( $segments ) ) {
		return better_youtube_embed_block_is_valid_video_id( $segments[1] ) ? $segments[1] : '';
	}

	return '';
}

/**
 * Checks whether parsed URL data has an HTTP(S) scheme.
 *
 * @param mixed $parts Parsed URL data.
 * @return bool
 */
function better_youtube_embed_block_is_valid_url_parts( $parts ) {
	if ( ! is_array( $parts ) ) {
		return false;
	}

	$scheme = strtolower( (string) ( $parts['scheme'] ?? '' ) );
	return in_array( $scheme, [ 'http', 'https' ], true );
}

/**
 * Extracts the video ID from a YouTube URL.
 *
 * @param string $url YouTube video, short or embed URL.
 * @return string The video ID, empty when the URL holds none.
 */
function better_youtube_embed_block_get_video_id( $url ) {
	if ( ! is_string( $url ) ) {
		return '';
	}

	if ( preg_match( '/[\x00-\x1F\x7F]/', $url ) ) {
		return '';
	}

	$url = trim( $url );
	if ( better_youtube_embed_block_is_valid_video_id( $url ) ) {
		return $url;
	}

	if ( preg_match( '/[\x00-\x20\x7F]/', $url ) ) {
		return '';
	}

	$parts = wp_parse_url( $url );
	if ( ! better_youtube_embed_block_is_valid_url_parts( $parts ) ) {
		return '';
	}

	$host = strtolower( (string) ( $parts['host'] ?? '' ) );

	$segments = array_values(
		array_filter(
			explode( '/', (string) ( $parts['path'] ?? '' ) ),
			static function ( $segment ) {
				return '' !== $segment;
			}
		)
	);

	return better_youtube_embed_block_get_video_id_from_parts(
		$host,
		$segments,
		(string) ( $parts['query'] ?? '' )
	);
}

/**
 * Validates a custom thumbnail URL before it is placed in an inline style.
 *
 * @param mixed $custom_thumbnail Custom thumbnail URL.
 * @return string The validated URL, or an empty string when it is unsafe.
 */
function better_youtube_embed_block_get_custom_thumbnail_url( $custom_thumbnail ) {
	if ( ! is_string( $custom_thumbnail ) ) {
		return '';
	}

	$url = trim( $custom_thumbnail );
	if ( '' === $url || preg_match( '/[\x00-\x20\x7F;()\\\\"\'<>]/', $url ) ) {
		return '';
	}

	$parts = wp_parse_url( $url );
	if ( ! is_array( $parts ) ) {
		return '';
	}

	$scheme = strtolower( (string) ( $parts['scheme'] ?? '' ) );
	$host   = (string) ( $parts['host'] ?? '' );
	if ( ! in_array( $scheme, [ 'http', 'https' ], true ) || '' === $host ) {
		return '';
	}

	return esc_url_raw( $url );
}

/**
 * Converts a `width/height` ratio into the padding percentage the player uses.
 *
 * @param string $aspect_ratio Ratio such as `16/9`. A single number is read as
 *                             the width, the height then defaults to `1`.
 * @return float Percentage, `0` when the ratio cannot be parsed.
 */
function better_youtube_embed_block_get_aspect_ratio_percentage( $aspect_ratio ) {
	$pattern = '/\A(?:(?P<width>(?:\d+(?:\.\d+)?|\.\d+))|(?P<ratio_width>\d+)\/(?P<height>[1-9]\d*))\z/';
	if ( ! is_string( $aspect_ratio ) || '' === $aspect_ratio || ! preg_match( $pattern, $aspect_ratio, $matches ) ) {
		return 0;
	}

	$width  = isset( $matches['ratio_width'] ) ? (float) $matches['ratio_width'] : (float) $matches['width'];
	$height = isset( $matches['height'] ) ? (float) $matches['height'] : 1.0;
	if ( $width <= 0 ) {
		return 0;
	}

	return (float) round( ( 1 / ( $width / $height ) ) * 100, 2 );
}

/**
 * Checks whether a value is a valid YouTube playlist ID.
 *
 * Playlist IDs use the same character set as video IDs, without the fixed
 * length.
 *
 * @param mixed $playlist_id Candidate playlist ID.
 * @return bool
 */
function better_youtube_embed_block_is_valid_playlist_id( $playlist_id ) {
	return is_string( $playlist_id ) && 1 === preg_match( '/\A[A-Za-z0-9_-]+\z/', $playlist_id );
}

/**
 * Collects the valid video IDs from the `videoIds` setting.
 *
 * The setting is free text in the editor (a comma-separated string) or an
 * array of IDs. Only tokens matching the video ID grammar survive; anything
 * else is dropped instead of being interpolated into the playlist string.
 *
 * @param mixed $video_ids Candidate video IDs, string or array.
 * @return string Comma-joined valid video IDs, empty when none are valid.
 */
function better_youtube_embed_block_sanitize_video_ids( $video_ids ) {
	if ( is_string( $video_ids ) ) {
		$video_ids = explode( ',', $video_ids );
	}

	if ( ! is_array( $video_ids ) ) {
		return '';
	}

	$valid = [];
	foreach ( $video_ids as $video_id ) {
		if ( is_string( $video_id ) ) {
			$video_id = trim( $video_id );
		}

		if ( better_youtube_embed_block_is_valid_video_id( $video_id ) ) {
			$valid[] = $video_id;
		}
	}

	return implode( ',', $valid );
}

/**
 * Builds the playlist parameter from the block settings.
 *
 * @param string $video_id Escaped video ID.
 * @param array  $settings Block `settings` attribute.
 * @return array Playlist parameters.
 */
function better_youtube_embed_block_get_playlist_params( $video_id, $settings ) {
	$mode = $settings['multipleMode'] ?? '';
	if ( 'multiple' === $mode && ( $settings['videoIds'] ?? false ) ) {
		// The editor interpolates the videoIds array into the playlist string,
		// which joins array elements with commas. Mirror that here, keeping only
		// the tokens the video ID grammar accepts.
		$video_ids = better_youtube_embed_block_sanitize_video_ids( $settings['videoIds'] );

		if ( '' !== $video_ids ) {
			return [ 'playlist' => "{$video_id},{$video_ids}" ];
		}
	}

	if ( 'playlist' === $mode && ( $settings['playlistId'] ?? false ) ) {
		if ( better_youtube_embed_block_is_valid_playlist_id( $settings['playlistId'] ) ) {
			return [ 'list' => $settings['playlistId'] ];
		}
	}

	return [];
}

/**
 * Builds the loop parameter from the block settings.
 *
 * @param string $video_id Escaped video ID.
 * @param array  $settings Block `settings` attribute.
 * @param array  $params   Existing player parameters.
 * @return array Loop parameters.
 */
function better_youtube_embed_block_get_loop_params( $video_id, $settings, $params ) {
	if ( 1 !== ( $settings['loop'] ?? '' ) ) {
		return [];
	}

	$loop_params = [ 'loop' => 1 ];
	if ( ! ( $params['playlist'] ?? false ) && ! ( $params['list'] ?? false ) ) {
		$loop_params['playlist'] = $video_id;
	}

	return $loop_params;
}

/**
 * Builds the YouTube player parameters from the block settings.
 *
 * @param string $video_id Escaped video ID.
 * @param array  $settings Block `settings` attribute.
 * @return array Player parameters, keyed by their query string name.
 */
function better_youtube_embed_block_get_player_params( $video_id, $settings ) {
	$settings = is_array( $settings ) ? $settings : [];
	$params   = better_youtube_embed_block_get_playlist_params( $video_id, $settings );
	$params   = array_merge( $params, better_youtube_embed_block_get_loop_params( $video_id, $settings, $params ) );

	if ( 0 === ( $settings['rel'] ?? '' ) ) {
		$params['rel'] = 0;
	}

	return $params;
}

/**
 * Gets the binding value for an attribute.
 *
 * @param string   $attribute_name Attribute name.
 * @param array    $attributes     Block attributes.
 * @param WP_Block $block_instance Block instance.
 * @return mixed|null The binding value, or null when no binding is available.
 */
function better_youtube_embed_block_get_binding_value( $attribute_name, $attributes, $block_instance ) {
	$block_binding = $attributes['metadata']['bindings'][ $attribute_name ] ?? [];

	if ( ! $block_binding || ! isset( $block_binding['source'] ) || ! is_string( $block_binding['source'] ) ) {
		return null;
	}

	$block_binding_source = get_block_bindings_source( $block_binding['source'] );
	if ( null === $block_binding_source ) {
		return null;
	}

	$source_args = ! empty( $block_binding['args'] ) && is_array( $block_binding['args'] ) ? $block_binding['args'] : [];
	return $block_binding_source->get_value( $source_args, $block_instance, $attribute_name );
}

/**
 * Allow binding URL and caption from a custom field
 */
add_filter(
	'block_bindings_supported_attributes_boldblocks/youtube-block',
	function ( $attributes ) {
		$attributes = [ 'url', 'caption' ];
		return $attributes;
	}
);

/**
 * Renders the caption markup.
 *
 * @param mixed $caption      Caption text.
 * @param mixed $caption_kses Whether to allow a limited set of inline tags.
 * @return string Caption markup, or an empty string when there is no caption.
 */
function better_youtube_embed_block_get_caption_html( $caption, $caption_kses ) {
	if ( ! is_scalar( $caption ) || '' === trim( (string) $caption ) ) {
		return '';
	}

	$allowed_html = [
		'em'     => [],
		'strong' => [],
		'br'     => [],
		'a'      => [
			'href'   => true,
			'target' => true,
			'rel'    => true,
			'title'  => true,
			'class'  => true,
		],
	];

	$content = $caption_kses ? wp_kses( (string) $caption, $allowed_html ) : esc_html( (string) $caption );

	return '<figcaption class="yb-caption">' . $content . '</figcaption>';
}

/**
 * Resolves the thumbnail URL for a video.
 *
 * @param string $video_id Video ID.
 * @param array  $args    Render arguments.
 * @return string Thumbnail URL.
 */
function better_youtube_embed_block_get_thumbnail_url( $video_id, $args ) {
	$custom_thumbnail = better_youtube_embed_block_get_custom_thumbnail_url( $args['customThumbnail'] ?? '' );
	if ( $custom_thumbnail ) {
		return $custom_thumbnail;
	}

	$image_name = ! empty( $args['isMaxResThumbnail'] ) ? 'maxresdefault' : 'hqdefault';
	$folder     = 'webp' === ( $args['thumbnailFormat'] ?? '' ) ? 'vi_webp' : 'vi';
	$extension  = 'webp' === ( $args['thumbnailFormat'] ?? '' ) ? 'webp' : 'jpg';

	return 'https://img.youtube.com/' . $folder . '/' . $video_id . '/' . $image_name . '.' . $extension;
}

/**
 * Resolves the accessible play label and overlay class.
 *
 * @param array $settings Block settings.
 * @return array {
 *     @type string $label Play button label.
 *     @type string $class Extra player class.
 * }
 */
function better_youtube_embed_block_get_overlay_data( $settings ) {
	$label = __( 'Play', 'better-youtube-embed-block' );
	$class = '';

	if ( $settings['showOverlayText'] ?? false ) {
		// Mirror the editor serializer: overlayText defaults to the translated
		// default string when the setting is absent. An explicitly empty value
		// disables the overlay (the JavaScript default only applies to
		// undefined, not to an empty string).
		$text = array_key_exists( 'overlayText', $settings )
			? $settings['overlayText']
			: __( 'Accept YouTube cookies and play', 'better-youtube-embed-block' );

		if ( is_scalar( $text ) && '' !== (string) $text ) {
			$label = (string) $text;
			$class = ' has-overlay';
		}
	}

	return [
		'label' => $label,
		'class' => $class,
	];
}

/**
 * Builds the lazy player markup.
 *
 * @param string $video_id      Escaped video ID.
 * @param array  $params        YouTube player parameters.
 * @param string $play_label    Accessible play button label.
 * @param string $overlay_class Extra player class.
 * @param string $thumbnail_url Thumbnail URL.
 * @return string Player markup.
 */
function better_youtube_embed_block_get_player_html( $video_id, $params, $play_label, $overlay_class, $thumbnail_url ) {
	$data_params = $params ? ' data-params="' . esc_attr( wp_json_encode( $params ) ) . '"' : '';

	return '<div class="yb-player' . $overlay_class . '" data-video-id="' . $video_id . '" data-title="' . esc_attr( $play_label ) . '"' . $data_params . ' style="background-image:url(' . esc_attr( $thumbnail_url ) . ')"><button type="button" class="yb-btn-play"><span class="visually-hidden">' . esc_html( $play_label ) . '</span></button></div>';
}

/**
 * Builds the rendered block markup for a valid video ID.
 *
 * @param string $video_id Video ID.
 * @param string $url      Source video URL.
 * @param array  $args     Render arguments.
 * @return string Rendered block markup.
 */
function better_youtube_embed_block_build_output( $video_id, $url, $args ) {
	$video_id      = esc_attr( $video_id );
	$caption       = better_youtube_embed_block_get_caption_html( $args['caption'] ?? '', $args['caption_kses'] ?? false );
	$thumbnail_url = better_youtube_embed_block_get_thumbnail_url( $video_id, $args );
	$aspect_ratio  = better_youtube_embed_block_get_aspect_ratio_percentage( $args['aspectRatio'] ?? '' );
	$settings      = is_array( $args['settings'] ?? [] ) ? $args['settings'] : [];
	$params        = better_youtube_embed_block_get_player_params( $video_id, $settings );
	$overlay       = better_youtube_embed_block_get_overlay_data( $settings );
	$player        = better_youtube_embed_block_get_player_html(
		$video_id,
		$params,
		$overlay['label'],
		$overlay['class'],
		$thumbnail_url
	);
	$style         = $aspect_ratio ? ' style="--byeb--aspect-ratio:' . $aspect_ratio . '%;"' : '';

	$output = '<figure class="wp-block-boldblocks-youtube-block"' . $style . '>' . $player . $caption . '</figure>';

	if ( $args['render_filters'] ?? true ) {
		// Nothing else enqueues the view assets outside `WP_Block::render()`.
		better_youtube_embed_block_enqueue_view_assets();
		$output = better_youtube_embed_block_render_filters( $output, $url, $args );
	}

	// The editor saves the block supports in the wrapper: mirror them here.
	return better_youtube_embed_block_apply_wrapper_attributes( $output, $args['wrapper_attributes'] ?? [] );
}

/**
 * Enqueues the block's view assets.
 *
 * WordPress enqueues the `viewScript` of a block type itself while rendering the
 * block, but only for blocks it renders through `WP_Block::render()`. The public
 * render API and the core/embed auto-conversion build markup outside of that
 * flow, so they have to enqueue the lazy-loading script and the block style
 * themselves.
 *
 * @return void
 */
function better_youtube_embed_block_enqueue_view_assets() {
	$handles = better_youtube_embed_block_get_view_asset_handles();

	if ( function_exists( 'wp_enqueue_script' ) ) {
		wp_enqueue_script( $handles['script'] );
	}

	// The public render API and the auto-conversion run outside core's block
	// render flow, which is what normally enqueues the block style. Enqueue it
	// here too so theme callers and converted embeds get the player CSS.
	if ( function_exists( 'wp_enqueue_style' ) ) {
		foreach ( $handles['styles'] as $style_handle ) {
			wp_enqueue_style( $style_handle );
		}
	}
}

/**
 * Resolves the view asset handles for the block.
 *
 * Prefers the handles WordPress registered for the block (from block.json).
 * The public render API and the core/embed auto-conversion run outside the
 * block render flow, where nothing else would enqueue them, so they fall
 * back to the default handle names.
 *
 * @return array{script: string, styles: string[]}
 */
function better_youtube_embed_block_get_view_asset_handles(): array {
	// class_exists, not function_exists: WP_Block_Type_Registry is a class.
	$registry   = class_exists( 'WP_Block_Type_Registry' ) ? WP_Block_Type_Registry::get_instance() : null;
	$block_type = null !== $registry ? $registry->get_registered( 'boldblocks/youtube-block' ) : null;

	$script = ( null !== $block_type && ! empty( $block_type->view_script_handles ) )
		? $block_type->view_script_handles[0]
		: 'boldblocks-youtube-block-view-script';

	$styles = ( null !== $block_type && ! empty( $block_type->style_handles ) )
		? $block_type->style_handles
		: [ 'boldblocks-youtube-block-style' ];

	return [
		'script' => $script,
		'styles' => $styles,
	];
}

/**
 * Runs the render filters for the block markup built by the public render API.
 *
 * A block rendered by WordPress already goes through `render_block` and
 * `render_block_boldblocks/youtube-block` in core's `WP_Block::render()`. The
 * public render API is also called outside of that flow (and by the core/embed
 * auto-conversion), where no render filters would run at all.
 *
 * Filters are applied here instead of by nesting a synthetic `WP_Block` render,
 * which ran them a second time on top of core's own pass for every block on the
 * page and exposed a synthetic block (holding only `url`) to filter callbacks.
 * The block handed to the filters is the parsed block shape WordPress uses, so
 * callbacks that inspect `$block['attrs']` keep working.
 *
 * @param string $html Built block markup.
 * @param string $url  Source video URL.
 * @param array  $args Render arguments.
 * @return string Filtered block markup.
 */
function better_youtube_embed_block_render_filters( $html, $url, $args ) {
	$block = [
		'blockName'    => 'boldblocks/youtube-block',
		'attrs'        => array_merge(
			[
				'url'               => $url,
				'isMaxResThumbnail' => intval( $args['isMaxResThumbnail'] ?? false ),
			],
			// Mirror the block's full attribute set so filter callbacks that
			// inspect `$block['attrs']` see what core would hand them.
			array_intersect_key(
				$args,
				array_flip( [ 'caption', 'thumbnailFormat', 'aspectRatio', 'customThumbnail', 'settings' ] )
			)
		),
		'innerBlocks'  => [],
		'innerHTML'    => $html,
		'innerContent' => [ $html ],
	];

	$instance = null;
	if ( class_exists( 'WP_Block_Type_Registry' ) ) {
		$block_type = WP_Block_Type_Registry::get_instance()->get_registered( 'boldblocks/youtube-block' );
		if ( null !== $block_type ) {
			$instance = new WP_Block( $block );
		}
	}

	/**
	 * Filters the content of a single block.
	 *
	 * @param string        $html     Block markup.
	 * @param array         $block    Parsed block.
	 * @param WP_Block|null $instance Block instance, when the block type is registered.
	 */
	$html = apply_filters( 'render_block', $html, $block, $instance );

	/**
	 * Filters the content of a single block, by block name.
	 *
	 * @param string        $html     Block markup.
	 * @param array         $block    Parsed block.
	 * @param WP_Block|null $instance Block instance, when the block type is registered.
	 */
	return apply_filters( 'render_block_boldblocks/youtube-block', $html, $block, $instance );
}

/**
 * The API to render a YouTube video URL as a better youtube embed block.
 *
 * @param array $args Render arguments. Supports `url`, `caption`,
 *                    `caption_kses`, `isMaxResThumbnail`, `thumbnailFormat`,
 *                    `aspectRatio`, `customThumbnail`, `settings`, `echo`, and
 *                    `wrapper_attributes`.
 * @return string Rendered block markup.
 */
function better_youtube_embed_block_render_block( $args ) {
	$args = wp_parse_args(
		$args,
		[
			'url'               => '',
			'caption'           => '',
			'caption_kses'      => false,
			'isMaxResThumbnail' => false,
			'thumbnailFormat'   => 'jpg',
			'aspectRatio'       => '',
			'customThumbnail'   => '',
			'settings'          => [],
			'render_filters'    => true,
			'echo'              => false,
		]
	);

	// Allow changing the args.
	$args = apply_filters( 'better_youtube_embed_block_render_block_args', $args );

	$url      = is_scalar( $args['url'] ?? '' ) ? (string) ( $args['url'] ?? '' ) : '';
	$video_id = better_youtube_embed_block_get_video_id( $url );
	$output   = '';

	if ( $video_id ) {
		$output = better_youtube_embed_block_build_output( $video_id, $url, $args );
	}

	if ( $args['echo'] ?? false ) {
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo $output;
	} else {
		return $output;
	}
}

/**
 * Checks whether a parsed block is a core YouTube embed.
 *
 * @param mixed $block Parsed block.
 * @return bool
 */
function better_youtube_embed_block_is_core_youtube_embed( $block ) {
	return is_array( $block ) && 'youtube' === ( $block['attrs']['providerNameSlug'] ?? '' );
}

/**
 * Checks whether core YouTube embeds should be converted.
 *
 * @return bool
 */
function better_youtube_embed_block_is_auto_conversion_enabled() {
	$constant_enabled = defined( 'BYEB_SPEED_UP_YOUTUBE_VIDEOS' ) && BYEB_SPEED_UP_YOUTUBE_VIDEOS;

	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
	return (bool) apply_filters( 'byeb_speed_up_youtube_videos', $constant_enabled );
}

/**
 * Gets the URL from a core embed block.
 *
 * @param array    $block          Parsed core/embed block.
 * @param WP_Block $block_instance Core/embed block instance.
 * @return string Core embed URL.
 */
function better_youtube_embed_block_get_core_embed_url( $block, $block_instance ) {
	if ( $block_instance instanceof WP_Block ) {
		return (string) ( $block_instance->attributes['url'] ?? '' );
	}

	return (string) ( $block['attrs']['url'] ?? '' );
}

/**
 * Converts a supported core YouTube embed to the lazy-loading block.
 *
 * @param string   $block_content Original core/embed markup.
 * @param array    $block         Parsed core/embed block.
 * @param WP_Block $block_instance Core/embed block instance.
 * @return string Converted markup, or the original markup when conversion is not possible.
 */
function better_youtube_embed_block_convert_core_embed( $block_content, $block, $block_instance ) {
	$block_content = (string) $block_content;
	if ( ! better_youtube_embed_block_is_core_youtube_embed( $block ) || ! better_youtube_embed_block_is_auto_conversion_enabled() ) {
		return $block_content;
	}

	$url = better_youtube_embed_block_get_core_embed_url( $block, $block_instance );
	if ( ! better_youtube_embed_block_get_video_id( $url ) ) {
		return $block_content;
	}

	$caption      = better_youtube_embed_block_get_saved_caption( $block_content );
	$wrapper      = better_youtube_embed_block_get_wrapper_attributes( $block_instance );
	$wrapper_args = [
		'class' => $wrapper['class'],
		'style' => better_youtube_embed_block_get_wrapper_style_string( $wrapper['style'] ),
	];
	$output       = better_youtube_embed_block_render_block(
		[
			'url'                => $url,
			'caption'            => $caption,
			'caption_kses'       => true,
			'wrapper_attributes' => $wrapper_args,
		]
	);

	return '' !== $output ? $output : $block_content;
}

/**
 * Force render the core/embed block as a better youtube embed block
 */
add_filter( 'render_block_core/embed', 'better_youtube_embed_block_convert_core_embed', 1000, 3 );

/**
 * Allow once click to play video on unsupported browsers
 */
if ( defined( 'BYEB_FORCE_IFRAME_ON_UNSUPPORTED_BROWSERS' ) && BYEB_FORCE_IFRAME_ON_UNSUPPORTED_BROWSERS ) {
	add_filter(
		'render_block_boldblocks/youtube-block',
		function ( $block_content ) {
			$block_reader = new \WP_HTML_Tag_Processor( $block_content );
			if ( $block_reader->next_tag() ) {
				$block_reader->add_class( 'ifr-unsupported' );
			}
			return $block_reader->get_updated_html();
		},
		10,
	);
}
