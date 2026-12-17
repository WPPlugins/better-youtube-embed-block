/**
 * WordPress dependencies
 */
import { useBlockProps, RichText } from '@wordpress/block-editor';

/**
 * Internal dependencies
 */
import BlockWrapper from './components/block-wrapper';
import Player from './components/player';
import { getVideoId, getStyle, getLegacyStyle, resolveOverlay } from './utils';

/**
 * The save function defines the way in which the different attributes should
 * be combined into the final markup, which is then serialized by the block
 * editor into `post_content`.
 *
 * @see https://developer.wordpress.org/block-editor/developers/block-api/block-edit-save/#save
 *
 * @param {Object}  props                       Block properties.
 * @param {Object}  props.attributes            Block attributes.
 * @param {Object}  [options]                   Save options.
 * @param {boolean} [options.legacyAspectRatio] Use the pre-normalization aspect-ratio format (`75.00%`), for the deprecated save version.
 * @return {Object} Element to render.
 */
export default function save( props, { legacyAspectRatio = false } = {} ) {
  const {
    attributes: {
      url,
      caption,
      aspectRatio,
      isMaxResThumbnail,
      thumbnailFormat = 'jpg',
      customThumbnail,
      settings,
    },
  } = props;

  // A `null` settings attribute (REST import, binding) must not crash the
  // serializer: destructuring defaults only apply to `undefined`.
  const {
    multipleMode,
    videoIds,
    playlistId,
    loop = 0,
    rel = 1,
  } = settings ?? {};

  const videoId = getVideoId( url );

  const params = {};

  if ( multipleMode ) {
    if ( multipleMode === 'multiple' && videoIds ) {
      params.playlist = `${ videoId },${ videoIds }`;
    } else if ( multipleMode === 'playlist' && playlistId ) {
      params.list = playlistId;
    }
  }

  if ( loop === 1 ) {
    params.loop = 1;
    if ( ! params?.playlist && ! params?.list ) {
      params.playlist = videoId;
    }
  }

  if ( rel === 0 ) {
    params.rel = 0;
  }

  const { hasOverlay, playLabel } = resolveOverlay( settings );
  const style = legacyAspectRatio
    ? getLegacyStyle( { aspectRatio } )
    : getStyle( { aspectRatio } );

  return (
    <BlockWrapper { ...useBlockProps.save( { style } ) }>
      { videoId && (
        <>
          <Player
            id={ videoId }
            includeDomId
            playLabel={ playLabel }
            hasOverlay={ hasOverlay }
            isMaxResThumbnail={ isMaxResThumbnail }
            thumbnailFormat={ thumbnailFormat }
            backgroundImage={ customThumbnail }
            params={ params }
          />
          { ! RichText.isEmpty( caption ) && (
            <RichText.Content
              className="yb-caption"
              tagName="figcaption"
              value={ caption }
            />
          ) }
        </>
      ) }
    </BlockWrapper>
  );
}
