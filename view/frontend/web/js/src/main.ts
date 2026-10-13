import { initBanner } from './banner';
import { init } from './index';

const api = init();
if (api) {
    initBanner(api);
}
