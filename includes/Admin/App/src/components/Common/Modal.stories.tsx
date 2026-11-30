import type { Meta, StoryObj } from '@storybook/react-vite';
import { useState } from 'react';
import Modal from './Modal';
import ButtonInput from '@/components/Inputs/ButtonInput';

const meta = {
	title: 'Overlays/Modal',
	component: Modal,
	args: {
		title: 'Delete this goal?',
		subtitle: 'Conversions for this goal are removed too.',
		content: <p>This cannot be undone.</p>,
		isOpen: false,
		onClose: () => {}
	},
	render: function Render( args ) {
		const [ isOpen, setIsOpen ] = useState( false );
		const close = () => setIsOpen( false );
		return (
			<>
				<ButtonInput btnVariant="danger" onClick={() => setIsOpen( true )}>Delete goal</ButtonInput>
				<Modal
					{...args}
					isOpen={isOpen}
					onClose={close}
					footer={
						<>
							<ButtonInput btnVariant="tertiary" onClick={close}>Cancel</ButtonInput>
							<ButtonInput btnVariant="danger" onClick={close}>Delete</ButtonInput>
						</>
					}
				/>
			</>
		);
	}
} satisfies Meta<typeof Modal>;

export default meta;
type Story = StoryObj<typeof meta>;

export const Confirm: Story = {};

export const FullWidth: Story = { args: { size: 'full', title: 'All pages', subtitle: '', content: <div className="h-64 rounded-md bg-white" /> } };
