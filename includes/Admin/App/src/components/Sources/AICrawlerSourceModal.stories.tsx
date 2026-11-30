import type { Meta, StoryObj } from '@storybook/react-vite';
import { useQueryClient } from '@tanstack/react-query';
import type { AICrawlerStatus } from '@/hooks/useAICrawlerData';
import { AICrawlerSourceModal } from './AICrawlerSourceModal';

const NOW_SECONDS = Math.floor( Date.now() / 1000 );

// Cloudflare as the active source, so the modal offers "Disconnect".
const CLOUDFLARE_STATUS: AICrawlerStatus = {
	active_source: 'cf',
	enabled: true,
	log_covered_range: null,
	cloudflare: {
		configured: true,
		zone_id: 'zone',
		zone_name: 'example.com',
		last_synced: NOW_SECONDS - 3600,
		last_error: ''
	},
	log_reader: {
		configured: false,
		enabled: false,
		path: '',
		state: {},
		candidates: []
	},
	cache_exclude: false
};

/**
 * Puts the AI crawler status in the query cache, so the modal reads the active source without the REST API.
 * The preview's query client never refetches, so the cached value stays. The summary (last sync) comes from the
 * mock API, which has none, so the modal shows its fallback for it.
 *
 * @param props        Props.
 * @param props.status Status to show.
 * @return The modal, open.
 */
const ModalWithStatus = ({ status }: { status: AICrawlerStatus }) => {
	const queryClient = useQueryClient();
	queryClient.setQueryData([ 'aiCrawlerStatus' ], status );
	return <AICrawlerSourceModal isOpen onClose={() => {}} onOpenWizard={() => {}} />;
};

const meta = {
	title: 'Overlays/AI crawler source modal',
	component: ModalWithStatus,
	globals: { license: 'pro' },
	parameters: {
		docs: {
			description: {
				component:
					'Shows where Burst gets its AI bot numbers from and lets the user switch or disconnect the source. Click "Disconnect" to see the red confirmation panel; switch the toolbar theme to check it in dark mode.'
			}
		}
	}
} satisfies Meta<typeof ModalWithStatus>;

export default meta;
type Story = StoryObj<typeof meta>;

export const Cloudflare: Story = { args: { status: CLOUDFLARE_STATUS } };
