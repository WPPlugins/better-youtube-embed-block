/**
 * Internal dependencies
 */
import { getSafeThumbnailUrl } from '../utils';

/**
 * Player component.
 *
 * @param {Object}  root0                   Component props.
 * @param {string}  root0.id                Video ID.
 * @param {boolean} root0.isMaxResThumbnail Whether to use a high-resolution thumbnail.
 * @param {string}  root0.thumbnailFormat   Thumbnail format.
 * @param {string}  root0.playLabel         Accessible play button label.
 * @param {boolean} root0.hasOverlay        Whether to show overlay text.
 * @param {string}  root0.backgroundImage   Custom thumbnail URL.
 * @param {Object}  root0.params            YouTube player parameters.
 * @param {boolean} root0.includeDomId      Whether to include the legacy DOM ID used by serialized block markup.
 * @return {Object} Player element.
 */
const Player = ( {
  id: videoId = '',
  isMaxResThumbnail = false,
  thumbnailFormat = 'jpg',
  playLabel,
  hasOverlay = false,
  backgroundImage,
  params = {},
  includeDomId = false,
} ) => {
  const customBackgroundImage = getSafeThumbnailUrl( backgroundImage );
  const folder = thumbnailFormat === 'webp' ? 'vi_webp' : 'vi';
  const extension = thumbnailFormat === 'webp' ? 'webp' : 'jpg';
  const resolvedBackgroundImage =
    customBackgroundImage ||
    `https://img.youtube.com/${ folder }/${ videoId }/${
      isMaxResThumbnail ? 'maxresdefault' : 'hqdefault'
    }.${ extension }`;

  return (
    <div
      { ...( includeDomId ? { id: `yb-video-${ videoId }` } : {} ) }
      className={ `yb-player${ hasOverlay ? ' has-overlay' : '' }` }
      data-video-id={ videoId }
      data-title={ playLabel }
      style={ { backgroundImage: `url(${ resolvedBackgroundImage })` } }
      { ...( Object.keys( params ).length
        ? { 'data-params': JSON.stringify( params ) }
        : {} ) }
    >
      <button type="button" className="yb-btn-play">
        <span className="visually-hidden">{ playLabel }</span>
      </button>
    </div>
  );
};
export default Player;
