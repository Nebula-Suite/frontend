/**
 * The no-route "Go back" link works without an inline handler (#191).
 */
import { afterEach, describe, expect, it, vi } from 'vitest';
import { goBack } from '../../ts/history-back';

function click(target: Element): MouseEvent {
    const event = new MouseEvent('click', { bubbles: true, cancelable: true });
    Object.defineProperty(event, 'target', { value: target });
    return event;
}

describe('goBack', () => {
    afterEach(() => {
        vi.restoreAllMocks();
        document.body.innerHTML = '';
    });

    it('goes back and cancels the jump to the top', () => {
        const back = vi.spyOn(history, 'back').mockImplementation(() => undefined);
        document.body.innerHTML = '<a href="#" data-history-back><span>Go back</span></a>';
        const event = click(document.querySelector('span') as Element);
        goBack(event);
        expect(back).toHaveBeenCalledOnce();
        expect(event.defaultPrevented).toBe(true);
    });

    it('ignores other links', () => {
        const back = vi.spyOn(history, 'back').mockImplementation(() => undefined);
        document.body.innerHTML = '<a href="#">Other</a>';
        const event = click(document.querySelector('a') as Element);
        goBack(event);
        expect(back).not.toHaveBeenCalled();
        expect(event.defaultPrevented).toBe(false);
    });
});
