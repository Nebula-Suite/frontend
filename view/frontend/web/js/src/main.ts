import { initBanner } from './banner';
import { startGating } from './gating';
import { init } from './index';
import { initLog } from './log';

// The log listens before init(), so no saved choice can slip past it.
initLog();
const api = init();
if (api) {
    initBanner(api);
    startGating(api);
}
