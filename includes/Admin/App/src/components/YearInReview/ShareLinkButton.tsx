import { useState } from 'react';
import { __ } from '@wordpress/i18n';
import { doAction } from '@/utils/api';
import { copyToClipboard } from '@/utils/copyToClipboard';
import { toast } from '@/utils/toast';
import OutroIcon from './OutroIcon';

interface ShareLinkButtonProps {
	className: string;
}

/**
 * Creates a link to the year in review that works without logging in for 30
 * days, and copies it. The link shares this story only, without sales.
 */
const ShareLinkButton = ({ className }: ShareLinkButtonProps ) => {
	const [ isBusy, setIsBusy ] = useState( false );

	const share = async() => {
		setIsBusy( true );
		try {
			const response = await doAction( 'get_share_token', {
				expiration: '30d',
				view_url: '#/year-in-review',
				shared_tabs: [ 'year-in-review' ]
			});
			if ( ! response?.share_url ) {
				toast.error( response?.message || __( 'The share link could not be created.', 'burst-statistics' ) );
				return;
			}
			await copyToClipboard( response.share_url );
			toast.success( __( 'Link copied. Anyone with it can watch this story for 30 days, without logging in.', 'burst-statistics' ) );
		} finally {
			setIsBusy( false );
		}
	};

	return (
		<button
			type="button"
			className={className}
			onClick={share}
			disabled={isBusy}
			aria-label={__( 'Copy share link', 'burst-statistics' )}
			title={__( 'Copy share link', 'burst-statistics' )}
		>
			<OutroIcon name="link" />
		</button>
	);
};

export default ShareLinkButton;
