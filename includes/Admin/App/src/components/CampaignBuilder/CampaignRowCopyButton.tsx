import React from 'react';
import { __, sprintf } from '@wordpress/i18n';
import { Check, Copy } from 'lucide-react';
import { copyTextToClipboard } from './campaignUrl';
import { useTimedCopiedFlag } from './useTimedCopiedFlag';

interface CampaignRowCopyButtonProps {
	url: string;
	label: string;
}

/**
 * Inline copy action button rendered per row inside the Campaigns datatable.
 *
 * @param {CampaignRowCopyButtonProps} props - Component props.
 * @return {JSX.Element} Copy icon button.
 */
export const CampaignRowCopyButton: React.FC<CampaignRowCopyButtonProps> = ({
	url,
	label
}) => {
	const { copied, triggerCopied } = useTimedCopiedFlag( 1600 );

	const handleCopy = async( e: React.MouseEvent<HTMLButtonElement> ) => {
		e.stopPropagation();
		const ok = await copyTextToClipboard( url );
		if ( ok ) {
			triggerCopied();
		}
	};

	return (
		<button
			type="button"
			onClick={ handleCopy }
			aria-label={ sprintf(

				/* translators: %s is the campaign or source name for the link being copied. */
				__( 'Copy link for %s', 'burst-statistics' ),
				label
			) }
			title={ copied ? __( 'Copied', 'burst-statistics' ) : __( 'Copy campaign link', 'burst-statistics' ) }
			className="inline-flex h-8 w-8 cursor-pointer items-center justify-center rounded-md border-0 bg-transparent text-text-gray transition-colors hover:bg-gray-100 hover:text-text-black"
		>
			{ copied ? (
				<Check size={ 15 } className="text-green-700" />
			) : (
				<Copy size={ 15 } />
			) }
		</button>
	);
};
