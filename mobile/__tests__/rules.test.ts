import { choiceFromServer, dataSaverOn, loadMedia } from '../src/lib/dataSaver';
import { startTab, visibleTabs } from '../src/lib/homes';

describe('data saver', () => {
    it('is on for mobile data by default and follows the person when they choose', () => {
        expect(dataSaverOn('auto', { type: 'cellular' })).toBe(true);
        expect(dataSaverOn('auto', { type: 'wifi', isExpensive: false })).toBe(false);
        expect(dataSaverOn('auto', { type: 'wifi', isExpensive: true })).toBe(true);
        expect(dataSaverOn('off', { type: 'cellular' })).toBe(false);
        expect(dataSaverOn('on', { type: 'wifi' })).toBe(true);
    });

    it('loads media only when allowed or tapped, never without a connection', () => {
        expect(loadMedia('auto', { type: 'cellular' }, false)).toBe(false);
        expect(loadMedia('auto', { type: 'cellular' }, true)).toBe(true);
        expect(loadMedia('off', { type: 'none' }, true)).toBe(false);
    });

    it("uses the website's low-data setting unless the phone has its own choice", () => {
        expect(choiceFromServer(true, null)).toBe('on');
        expect(choiceFromServer(false, null)).toBe('auto');
        expect(choiceFromServer(true, 'off')).toBe('off');
    });
});

describe('role homes', () => {
    it('shows learning and the inbox to everyone, and the homes a person has', () => {
        expect(visibleTabs(['learner']).map((t) => t.name)).toEqual(['index', 'inbox']);
        expect(visibleTabs(['learner', 'founder', 'investor']).map((t) => t.name)).toEqual(['index', 'founder', 'investor', 'inbox']);
        expect(startTab(['learner', 'mentor'])).toBe('mentor');
        expect(startTab(['learner'])).toBe('index');
    });
});
