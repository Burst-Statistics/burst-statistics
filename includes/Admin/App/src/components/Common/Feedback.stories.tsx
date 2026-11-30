import type { Meta, StoryObj } from '@storybook/react-vite';
import { LoadingSpinner } from './LoadingSpinner';
import { InsightCallout } from './InsightCallout';
import { BurstToastContainer } from './Toast/ToastContainer';
import ButtonInput from '@/components/Inputs/ButtonInput';
import { toast } from '@/utils/toast';

const meta = {
	title: 'Feedback/Status',
	parameters: {
		docs: {
			description: {
				component:
					'Loading, insights and toasts. Insights are conclusion-first sentences under a chart. Toasts confirm an action the user just took; they never carry information the user needs later.'
			}
		}
	}
} satisfies Meta;

export default meta;
type Story = StoryObj<typeof meta>;

export const Spinner: Story = { render: () => <LoadingSpinner /> };

export const Insight: Story = {
	render: () => (
		<InsightCallout className="max-w-md">
			Mobile visitors convert 40% less than desktop visitors. Check the checkout on small screens.
		</InsightCallout>
	)
};

export const Toasts: Story = {
	render: () => (
		<div className="flex gap-3">
			<ButtonInput btnVariant="tertiary" onClick={() => toast.success( 'Settings saved' )}>Success</ButtonInput>
			<ButtonInput btnVariant="tertiary" onClick={() => toast.error( 'Could not save settings' )}>Error</ButtonInput>
			<ButtonInput btnVariant="tertiary" onClick={() => toast.info( 'Data is being archived' )}>Info</ButtonInput>
			<ButtonInput btnVariant="tertiary" onClick={() => toast.warning( 'License expires in 7 days' )}>Warning</ButtonInput>
			<BurstToastContainer />
		</div>
	)
};
