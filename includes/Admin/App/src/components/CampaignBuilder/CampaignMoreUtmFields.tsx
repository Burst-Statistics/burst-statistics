import React from 'react';
import { __ } from '@wordpress/i18n';
import { AlertCircle, ChevronDown, ChevronUp } from 'lucide-react';

interface CampaignMoreUtmFieldsProps {
	moreOpen: boolean;
	noSource: boolean;
	source: string;
	medium: string;
	term: string;
	content: string;
	onToggle: () => void;
	onSourceChange: ( value: string ) => void;
	onMediumChange: ( value: string ) => void;
	onTermChange: ( value: string ) => void;
	onContentChange: ( value: string ) => void;
}

/**
 * Collapsible advanced UTM parameter fields and empty-source warning banner.
 *
 * @param {CampaignMoreUtmFieldsProps} props - Component props.
 * @return {JSX.Element} UTM options section.
 */
export const CampaignMoreUtmFields: React.FC<CampaignMoreUtmFieldsProps> = ({
	moreOpen,
	noSource,
	source,
	medium,
	term,
	content,
	onToggle,
	onSourceChange,
	onMediumChange,
	onTermChange,
	onContentChange
}) => (
	<div className="flex flex-col gap-3">
		<button
			type="button"
			aria-expanded={ moreOpen }
			onClick={ onToggle }
			className="flex h-8 cursor-pointer items-center gap-1.5 self-start border-0 bg-transparent p-0 text-base font-semibold text-green-700 hover:text-green-800"
		>
			{ moreOpen ? <ChevronUp size={ 14 } /> : <ChevronDown size={ 14 } /> }
			<span>
				{ moreOpen ?
					__( 'Fewer UTM options', 'burst-statistics' ) :
					__( 'More UTM options', 'burst-statistics' ) }
			</span>
		</button>

		{ moreOpen && (
			<div className="grid grid-cols-2 gap-2.5">
				<div className="flex flex-col gap-1">
					<label htmlFor="bc-source" className="text-sm font-semibold text-text-black">
						{ __( 'Source', 'burst-statistics' ) }
					</label>
					<input
						id="bc-source"
						type="text"
						value={ source }
						onChange={ ( e ) => onSourceChange( e.target.value ) }
						placeholder={ __( 'e.g. newsletter', 'burst-statistics' ) }
						className="h-9 w-full box-border rounded-md border border-gray-400 bg-white px-2.5 text-base text-text-black focus:border-primary focus:outline-none focus:ring-1 focus:ring-primary"
					/>
				</div>

				<div className="flex flex-col gap-1">
					<label htmlFor="bc-medium" className="text-sm font-semibold text-text-black">
						{ __( 'Medium', 'burst-statistics' ) }
					</label>
					<input
						id="bc-medium"
						type="text"
						value={ medium }
						onChange={ ( e ) => onMediumChange( e.target.value ) }
						placeholder={ __( 'e.g. email', 'burst-statistics' ) }
						className="h-9 w-full box-border rounded-md border border-gray-400 bg-white px-2.5 text-base text-text-black focus:border-primary focus:outline-none focus:ring-1 focus:ring-primary"
					/>
				</div>

				<div className="flex flex-col gap-1">
					<label htmlFor="bc-term" className="text-sm font-semibold text-text-black">
						{ __( 'Term', 'burst-statistics' ) }{' '}
						<span className="font-normal text-text-gray">
							{ __( '(optional)', 'burst-statistics' ) }
						</span>
					</label>
					<input
						id="bc-term"
						type="text"
						value={ term }
						onChange={ ( e ) => onTermChange( e.target.value ) }
						className="h-9 w-full box-border rounded-md border border-gray-400 bg-white px-2.5 text-base text-text-black focus:border-primary focus:outline-none focus:ring-1 focus:ring-primary"
					/>
				</div>

				<div className="flex flex-col gap-1">
					<label htmlFor="bc-content" className="text-sm font-semibold text-text-black">
						{ __( 'Content', 'burst-statistics' ) }{' '}
						<span className="font-normal text-text-gray">
							{ __( '(optional)', 'burst-statistics' ) }
						</span>
					</label>
					<input
						id="bc-content"
						type="text"
						value={ content }
						onChange={ ( e ) => onContentChange( e.target.value ) }
						placeholder={ __( 'e.g. header-button', 'burst-statistics' ) }
						className="h-9 w-full box-border rounded-md border border-gray-400 bg-white px-2.5 text-base text-text-black focus:border-primary focus:outline-none focus:ring-1 focus:ring-primary"
					/>
				</div>
			</div>
		) }

		{ noSource && (
			<div className="flex gap-2 rounded-md border border-yellow-400 bg-yellow-50 px-3 py-2.5 text-sm leading-4 text-yellow-950">
				<AlertCircle size={ 16 } className="shrink-0" />
				<span>
					{ __( 'Add a source, so Burst knows where these visitors came from.', 'burst-statistics' ) }
				</span>
			</div>
		) }
	</div>
);
