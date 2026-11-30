import type { Meta, StoryObj } from '@storybook/react-vite';
import UptimeFooter from './UptimeFooter';

const MINUTE_MS = 60000;
const NOW = Date.now();

/**
 * ISO time a number of minutes ago.
 *
 * @param minutes Minutes before now.
 * @return ISO 8601 time.
 */
const minutesAgo = ( minutes: number ): string => new Date( NOW - minutes * MINUTE_MS ).toISOString();

/**
 * Minutes of downtime per day for the 30-day bar, oldest first, with the given minutes on the last days.
 *
 * @param lastDays Minutes for the most recent days, oldest first; today last.
 * @return 30 values.
 */
const dailyDowntime = ( lastDays: number[] = []): number[] => [
	...Array.from({ length: 30 - lastDays.length }, () => 0 ),
	...lastDays
];

const CONFIRMED = [ { address: 'owner@example.com', state: 'confirmed' } ];
const PENDING = [ { address: 'owner@example.com', state: 'pending' } ];

// The fields of `Uptime::get_status()` that the footer reads; stories override what they show.
const BASE = {
	canManage: true,
	tier: 'pro',
	checkInterval: 5,
	uptimePercent: '100%',
	incidents: [],
	emails: CONFIRMED,
	dailyDowntime: dailyDowntime(),
	dailyDowntimeAt: new Date( NOW ).toISOString()
};

/**
 * The footer at the bottom of the Today block, in a card of that block's width.
 *
 * @param props        Story props.
 * @param props.uptime Uptime status as the today endpoint returns it.
 * @return The rendered footer.
 */
const FooterInCard = ({ uptime }: { uptime: Record<string, unknown> }) => (
	<div className="w-[360px] overflow-hidden rounded-xl bg-white shadow-sm">
		<div className="flex justify-between px-5 py-2.5 text-sm text-text-black">
			<span>Average time on page</span>
			<span className="font-semibold">00:00</span>
		</div>
		<UptimeFooter uptime={uptime} />
	</div>
);

const meta = {
	title: 'Blocks/Uptime footer',
	component: FooterInCard,
	parameters: {
		docs: {
			description: {
				component:
					'Uptime state at the bottom of the Today block, from the `uptime` key of the today endpoint (`Uptime::get_status()`). The 30-day bar colours a day from Pro incidents or, for both tiers, the daily downtime summary. After an outage today, a site that is up again gets a green tick at the end. Switch the toolbar theme to check dark mode.'
			}
		}
	}
} satisfies Meta<typeof FooterInCard>;

export default meta;
type Story = StoryObj<typeof meta>;

export const Online: Story = {
	args: { uptime: { ...BASE, status: 'good' } }
};

export const BackOnlineAfterOutageToday: Story = {
	name: 'Back online after an outage today',
	args: {
		uptime: {
			...BASE,
			status: 'good',
			uptimePercent: '99.88%',
			incidents: [ { start: minutesAgo( 95 ), end: minutesAgo( 90 ), duration: '5 min', cause: 'HTTP 500' } ],
			dailyDowntime: dailyDowntime([ 5 ])
		}
	}
};

export const FreeWithOutages: Story = {
	name: 'Free, outages from the daily summary',

	// A valid license makes the footer show Pro, whatever the tier, so this story runs without one.
	globals: { license: 'free' },
	args: {
		uptime: {
			...BASE,
			status: 'good',
			tier: 'free',
			checkInterval: 20,
			uptimePercent: '99.1%',
			dailyDowntime: dailyDowntime([ 0, 0, 80, 0, 0, 0, 20 ])
		}
	}
};

export const Down: Story = {
	args: {
		uptime: {
			...BASE,
			status: 'down',
			incidents: [ { start: minutesAgo( 12 ), end: null, duration: '12 min', cause: 'HTTP 500' } ]
		}
	}
};

export const DownWithoutConfirmedAddress: Story = {
	name: 'Down, no confirmed address',
	args: {
		uptime: {
			...BASE,
			status: 'down',
			emails: PENDING,
			incidents: [ { start: minutesAgo( 12 ), end: null, duration: '12 min', cause: 'Connection timeout' } ]
		}
	}
};

export const WaitingForFirstCheck: Story = {
	name: 'Waiting for the first check, address pending',

	args: { uptime: { ...BASE, status: 'checking', emails: PENDING } }
};

export const Blocked: Story = {
	args: { uptime: { ...BASE, status: 'blocked' } }
};

export const Off: Story = {
	args: { uptime: { ...BASE, status: 'off' } }
};
