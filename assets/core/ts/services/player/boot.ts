import { type TutorPlayer } from '@Core/ts/types/player';

import { defineVideoPlayer } from './elements';
import { playerServiceMeta } from './PlayerService';

// Imported by ./index before it registers the skin. The host class must be defined first: the
// skin's controls resolve the player store context once, when they upgrade, so a skin defined
// before this host leaves every control unbound. The vendor's packaged-skin snippet imports the
// player module before the skin module for the same reason.

// Listen before defining: declared elements upgrade, and announce themselves, during define.
// The service untracks a player through its own `dispose` event.
document.addEventListener('tutor-player:ready', (event) => {
  playerServiceMeta.instance.track((event as CustomEvent<{ player: TutorPlayer }>).detail.player);
});

defineVideoPlayer();
