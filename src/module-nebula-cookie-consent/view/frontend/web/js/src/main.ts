import { initBanner } from './banner';
import { startGating } from './gating';
import { init } from './index';
import { initLog } from './log';
import { startScanner } from './scanner';

// The log listens before init(), so no saved choice can slip past it.
initLog();
const api = init();
if (api) {
    initBanner(api);
    startGating(api);
    startScanner();
}
