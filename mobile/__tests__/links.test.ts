import { targetFor } from '../src/lib/links';

describe('notification links', () => {
    it('opens the matching screen in the app', () => {
        expect(targetFor('/escrow/GE-ABCDEFGH')).toEqual({ screen: '/payment/GE-ABCDEFGH' });
        expect(targetFor('/investor/pitches/lima-water')).toEqual({ screen: '/pitch/lima-water' });
        expect(targetFor('/learning/courses/start-here/lessons/4')).toEqual({ screen: '/course/start-here' });
        expect(targetFor('/ventures/lima-water/updates')).toEqual({ screen: '/founder' });
        expect(targetFor('/investor/portfolio/lima-water')).toEqual({ screen: '/investor' });
    });

    it("opens a mentor's milestone review in the app only when it is waiting for them", () => {
        expect(targetFor('/milestones/12', [12])).toEqual({ screen: '/review/12' });
        expect(targetFor('/milestones/12', [])).toEqual({ web: '/milestones/12' });
    });

    it('sends everything else to the website, and never off the site', () => {
        expect(targetFor('/admin/escrow?status=refund_due')).toEqual({ web: '/admin/escrow?status=refund_due' });
        expect(targetFor('//evil.example')).toEqual({ screen: '/inbox' });
        expect(targetFor('https://evil.example')).toEqual({ screen: '/inbox' });
        expect(targetFor(null)).toEqual({ screen: '/inbox' });
    });
});
