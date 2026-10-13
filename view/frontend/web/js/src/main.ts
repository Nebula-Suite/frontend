import { initBanner } from './banner';
import { startGating } from './gating';
import { init } from './index';

const api = init();
if (api) {
    initBanner(api);
    startGating(api);
}
