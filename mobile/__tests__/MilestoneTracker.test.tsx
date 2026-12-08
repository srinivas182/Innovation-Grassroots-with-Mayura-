import { render, screen } from '@testing-library/react-native';

import { MilestoneTracker } from '../src/components/MilestoneTracker';

describe('MilestoneTracker', () => {
    it('shows each stage, the at-risk flag and what was released from the payment', async () => {
        await render(
            <MilestoneTracker
                amount={100000}
                parts={{ '1': 40000 }}
                plan={{
                    status: 'published',
                    publishedOn: '1 Jan 2027',
                    milestones: [
                        {
                            id: 1,
                            position: 1,
                            title: 'Round verified',
                            evidence: '-',
                            percent: 40,
                            dueOn: null,
                            status: 'released',
                            statusLabel: 'Released',
                        },
                        {
                            id: 2,
                            position: 2,
                            title: '100 paying households',
                            evidence: 'List',
                            percent: 60,
                            dueOn: 'Mar 1, 2027',
                            status: 'pending',
                            statusLabel: 'Not yet due',
                            atRisk: true,
                        },
                    ],
                }}
            />,
        );
        expect(await screen.findByText('2. 100 paying households')).toBeTruthy();
        expect(screen.getByText('At risk: monthly update late')).toBeTruthy();
        expect(screen.getByText(/R40.000 of your money released/)).toBeTruthy();
    });
});
