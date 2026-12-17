/**
 * WordPress dependencies
 */
import { __ } from '@wordpress/i18n';

/**
 * Labels
 */
export const playText = __( 'Play', 'better-youtube-embed-block' );
export const defaultOverlayText = __(
  'Accept YouTube cookies and play',
  'better-youtube-embed-block'
);

const videoIdPattern = /^[a-zA-Z0-9_-]{11}$/;
const shortHosts = new Set( [ 'youtu.be', 'www.youtu.be' ] );
const videoHosts = new Set( [
  'youtube.com',
  'www.youtube.com',
  'm.youtube.com',
  'music.youtube.com',
  'youtube-nocookie.com',
  'www.youtube-nocookie.com',
] );

/**
 * Extracts a YouTube video ID from a supported URL or bare ID.
 *
 * @param {string} url YouTube URL or video ID.
 * @return {string} Video ID, or an empty string when none was found.
 */
export function getVideoId( url ) {
  if ( typeof url !== 'string' ) {
    return '';
  }

  if ( /[\u0000-\u001F\u007F]/.test( url ) ) {
    return '';
  }

  const value = url.trim();
  if ( videoIdPattern.test( value ) ) {
    return value;
  }

  if ( /[\u0000-\u0020\u007F]/.test( value ) ) {
    return '';
  }

  // `new URL()` silently repairs a missing or doubled slash after the scheme
  // (`https:/youtu.be/...`, `https:///youtu.be/...`), while the server parser
  // rejects both. Requiring `://` followed by a host keeps both parsers
  // accepting exactly the same URLs.
  if ( ! /^https?:\/\/[^/\\]/i.test( value ) ) {
    return '';
  }

  let parsedUrl;
  try {
    parsedUrl = new URL( value );
  } catch {
    return '';
  }

  if ( ! [ 'http:', 'https:' ].includes( parsedUrl.protocol ) ) {
    return '';
  }

  const host = parsedUrl.hostname.toLowerCase();
  const segments = parsedUrl.pathname.split( '/' ).filter( Boolean );

  if ( shortHosts.has( host ) ) {
    return segments.length === 1 && videoIdPattern.test( segments[ 0 ] )
      ? segments[ 0 ]
      : '';
  }

  if ( ! videoHosts.has( host ) ) {
    return '';
  }

  const route = ( segments[ 0 ] ?? '' ).toLowerCase();
  if ( route === 'watch' && segments.length === 1 ) {
    let videoId = '';
    let foundVideoId = false;
    let hasDuplicateVideoId = false;
    parsedUrl.searchParams.forEach( ( queryValue, key ) => {
      if ( key.toLowerCase() !== 'v' ) {
        return;
      }

      if ( foundVideoId ) {
        hasDuplicateVideoId = true;
        return;
      }

      foundVideoId = true;
      videoId = queryValue;
    } );

    return ! hasDuplicateVideoId && videoIdPattern.test( videoId )
      ? videoId
      : '';
  }

  if (
    [ 'embed', 'v', 'shorts', 'live' ].includes( route ) &&
    segments.length === 2 &&
    videoIdPattern.test( segments[ 1 ] )
  ) {
    return segments[ 1 ];
  }

  return '';
}

/**
 * Validates a custom thumbnail URL before it is placed in an inline style.
 *
 * @param {string} url Custom thumbnail URL.
 * @return {string} Valid URL, or an empty string when it is unsafe.
 */
export function getSafeThumbnailUrl( url ) {
  if ( typeof url !== 'string' ) {
    return '';
  }

  const value = url.trim();
  if ( ! value || /[\u0000-\u0020\u007F;()\\"'<>]/.test( value ) ) {
    return '';
  }

  try {
    const parsedUrl = new URL( value );
    if ( ! [ 'http:', 'https:' ].includes( parsedUrl.protocol ) ) {
      return '';
    }
  } catch {
    return '';
  }

  return value;
}

/**
 * Builds the YouTube oEmbed request URL for a video URL.
 *
 * The video URL is percent-encoded so its own `?`/`&` characters cannot
 * truncate the oEmbed query string.
 *
 * @param {string} url Video URL or ID.
 * @return {string} The oEmbed request URL.
 */
export function getOEmbedUrl( url ) {
  return `https://www.youtube.com/oembed?format=json&url=${ encodeURIComponent(
    url
  ) }`;
}

/**
 * Resolves the overlay state from the block settings.
 *
 * Mirrors the PHP renderer: the default overlay text applies only when the
 * `overlayText` key is absent; an explicitly empty value disables the overlay
 * (the destructuring default only applies to `undefined`).
 *
 * @param {Object} [settings] Block settings.
 * @return {Object} Element with `hasOverlay` and `playLabel`.
 */
export function resolveOverlay( settings ) {
  const resolved = { hasOverlay: false, playLabel: playText };
  const config = settings ?? {};

  if ( ! config.showOverlayText ) {
    return resolved;
  }

  const text = Object.prototype.hasOwnProperty.call( config, 'overlayText' )
    ? config.overlayText
    : defaultOverlayText;

  // PHP's `is_scalar( $text ) && '' !== (string) $text`: strings, numbers and
  // booleans count as text; null and objects do not.
  const isScalar =
    null !== text && [ 'string', 'number', 'boolean' ].includes( typeof text );

  if ( isScalar && '' !== String( text ) ) {
    resolved.hasOverlay = true;
    resolved.playLabel = String( text );
  }

  return resolved;
}

export function getStyle( { aspectRatio } ) {
  let style = {};
  const validPattern = /^((\.\d+)|(\d+(\.\d+)?)|(\d+\/([1-9]\d*)))$/;
  if ( aspectRatio && validPattern.test( aspectRatio ) ) {
    const parts = aspectRatio.split( '/' );
    const aspectRatioValue =
      parts.length > 1 ? parseFloat( parts[ 0 ] / parts[ 1 ] ) : parts[ 0 ];

    if ( aspectRatioValue && ! isNaN( aspectRatioValue ) ) {
      style = {
        // Rounded to two decimals and stripped of trailing zeros so the
        // editor markup matches what the PHP renderer emits (`75%`, not
        // `75.00%`) and the saved block does not change on the front end.
        '--byeb--aspect-ratio': `${ String(
          parseFloat( ( 100 / aspectRatioValue ).toFixed( 2 ) )
        ) }%`,
      };
    }
  }

  return style;
}

// Legacy aspect-ratio serializer, byte-identical to the pre-normalization
// output (two fixed decimals: `75.00%`). Markup saved before the fix carries
// that padded value; the deprecated save version in index.js reproduces it so
// existing posts keep validating. New saves use getStyle().
export function getLegacyStyle( { aspectRatio } ) {
  let style = {};
  const validPattern = /^((\.\d+)|(\d+(\.\d+)?)|(\d+\/([1-9]\d*)))$/;
  if ( aspectRatio && validPattern.test( aspectRatio ) ) {
    const parts = aspectRatio.split( '/' );
    const aspectRatioValue =
      parts.length > 1 ? parseFloat( parts[ 0 ] / parts[ 1 ] ) : parts[ 0 ];

    if ( aspectRatioValue && ! isNaN( aspectRatioValue ) ) {
      style = {
        '--byeb--aspect-ratio': `${ parseFloat(
          100 / aspectRatioValue
        ).toFixed( 2 ) }%`,
      };
    }
  }

  return style;
}
