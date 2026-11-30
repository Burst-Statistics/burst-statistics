import React, { useEffect, useRef, useState } from 'react';
import { __, sprintf } from '@wordpress/i18n';
import Icon from '@/utils/Icon';
import CheckboxGroupInput from '@/components/Inputs/CheckboxGroupInput';
import { ContentRecommendationIdea, getDraftContent } from '@/api/getContentRecommendationsData';
import { EditorErrorNotice } from './EditorErrorNotice';
import { EditorModal } from './EditorModal';
import { insertDraftIntoPost } from './insertDraftIntoPost';

interface CreateDraftModalProps {
	idea: ContentRecommendationIdea | null;
	isOpen: boolean;
	onClose: () => void;
}

interface CreateDraftModalContentProps {
	idea: ContentRecommendationIdea;
	isOpen: boolean;
	onClose: () => void;
}

const CreateDraftModalContent: React.FC<CreateDraftModalContentProps> = ({
	idea,
	isOpen,
	onClose
}) => {
	const titles = idea.alternate_titles && 0 < idea.alternate_titles.length ?
		[ idea.title, ...idea.alternate_titles ] :
		[ idea.title ];

	const [ selectedTitle, setSelectedTitle ] = useState( idea.title );

	// Every section starts selected; the keys are the outline indexes as strings.
	const [ selectedSections, setSelectedSections ] = useState<string[]>( () => idea.outline.map( ( _, idx ) => String( idx ) ) );
	const [ instructions, setInstructions ] = useState( '' );
	const [ isCreating, setIsCreating ] = useState( false );
	const [ createError, setCreateError ] = useState<unknown>( null );
	const [ creationMode, setCreationMode ] = useState<'outline' | 'full'>( 'outline' );

	// False once the modal is closed, so a response that arrives later is ignored.
	const isMounted = useRef( true );
	useEffect( () => {
		isMounted.current = true;
		return () => {
			isMounted.current = false;
		};
	}, []);

	const hasSections = 0 < selectedSections.length;

	const handleCreateDraft = async( mode: 'outline' | 'full' = 'outline' ) => {
		setIsCreating( true );
		setCreationMode( mode );
		setCreateError( null );
		try {
			const activeOutline = idea.outline.filter( ( _, idx ) => selectedSections.includes( String( idx ) ) );
			const draft = await getDraftContent( selectedTitle, activeOutline, mode, instructions );

			// Closed while the request ran: the author cancelled, so the post stays as it is.
			if ( ! isMounted.current ) {
				return;
			}
			insertDraftIntoPost( draft.title, draft.content );

			// The draft is in the post now: close the modal so it is in view.
			onClose();
		} catch ( error ) {
			setCreateError( error );
		} finally {
			if ( isMounted.current ) {
				setIsCreating( false );
			}
		}
	};

	const footer = (
		<>
			<button
				type="button"
				onClick={ onClose }
				className="rounded-md border border-gray-400 bg-white px-4 py-2 text-xs font-medium text-text-black hover:bg-gray-100 transition-colors cursor-pointer"
			>
				{ __( 'Cancel', 'burst-statistics' ) }
			</button>

			<button
				type="button"
				onClick={ () => handleCreateDraft( 'outline' ) }
				disabled={ isCreating || ! hasSections }
				className="inline-flex items-center gap-1.5 rounded-md border border-gray-400 bg-white px-4 py-2 text-xs font-medium text-text-black hover:bg-gray-100 disabled:opacity-50 transition-colors cursor-pointer"
			>
				{ isCreating && 'outline' === creationMode && <Icon name="loading" size={ 13 } /> }
				{ __( 'Add outline only', 'burst-statistics' ) }
			</button>

			<button
				type="button"
				onClick={ () => handleCreateDraft( 'full' ) }
				disabled={ isCreating || ! hasSections }
				className="inline-flex items-center gap-1.5 rounded-md bg-primary hover:bg-primary-600 px-4 py-2 text-xs font-semibold text-white disabled:opacity-50 transition-colors shadow-xs cursor-pointer"
			>
				<Icon name={ isCreating && 'full' === creationMode ? 'loading' : 'sparkles' } size={ 13 } color="white" />
				{ __( 'Write full draft', 'burst-statistics' ) }
			</button>
		</>
	);

	return (
		<EditorModal
			isOpen={ isOpen }
			onClose={ onClose }
			title={ __( 'Create draft', 'burst-statistics' ) }
			iconName="file-text"
			iconColor="green"
			footer={ footer }
		>
			<EditorErrorNotice error={ createError } />

			{ /* Closest Existing Post (Search Console Signal) */ }
			{ idea.closest_post && (
				<div className="flex flex-col gap-1.5 rounded-lg bg-amber-50 border border-amber-300 p-3.5 text-xs text-amber-900">
					<span className="font-semibold block leading-relaxed text-amber-950">
						{ idea.closest_post.recommendation }
					</span>
					<div>
						<a
							href={ idea.closest_post.edit_url }
							target="_blank"
							rel="noreferrer"
							className="inline-flex items-center gap-1 text-amber-800 underline font-medium hover:text-amber-950"
						>
							{ __( 'View/edit closest post', 'burst-statistics' ) } →
						</a>
					</div>
				</div>
			) }

			{ /* Title Selection */ }
			<div className="flex flex-col gap-2.5">
				<label className="font-semibold text-text-black block text-sm">
					{ __( 'Choose article title', 'burst-statistics' ) }
				</label>
				<div className="flex flex-col gap-2">
					{ titles.map( ( titleOption, idx ) => {
						const isSelected = selectedTitle === titleOption;
						return (
							<label
								key={ idx }
								className={ `flex items-center gap-3 rounded-lg border px-3.5 py-3 cursor-pointer transition-all focus-within:ring-2 focus-within:ring-primary/40 ${
									isSelected ?
										'border-primary bg-primary/5 ring-1 ring-primary' :
										'border-gray-300 bg-white hover:bg-gray-50'
								}` }
							>
								{ /* The native radio stays for keyboard and screen readers; the drawn one looks the same in every browser and color scheme. */ }
								<input
									type="radio"
									name="burst-idea-title"
									checked={ isSelected }
									onChange={ () => setSelectedTitle( titleOption ) }
									className="sr-only"
								/>
								<span
									aria-hidden="true"
									className={ `flex h-4 w-4 shrink-0 items-center justify-center rounded-full border bg-white ${
										isSelected ? 'border-primary' : 'border-gray-400'
									}` }
								>
									{ isSelected && <span className="h-2 w-2 rounded-full bg-primary"></span> }
								</span>
								<span className="text-xs font-medium text-text-black leading-snug">
									{ titleOption }
								</span>
							</label>
						);
					}) }
				</div>
			</div>

			{ /* Outline Section Checklist */ }
			<div className="flex flex-col gap-2.5 border-t border-gray-200 pt-6">
				<div className="flex items-center justify-between">
					<label className="font-semibold text-text-black block text-sm">
						{ __( 'Included sections', 'burst-statistics' ) }
					</label>
					<span className="text-xs text-text-gray font-mono">
						{ sprintf(

							/* translators: %d: estimated number of words of the full draft. */
							__( 'About %d words', 'burst-statistics' ),
							idea.estimated_words
						) }
					</span>
				</div>
				<div className="rounded-lg border border-gray-300 bg-gray-50 p-3 text-xs font-medium text-text-black">
					<CheckboxGroupInput
						id="burst-outline-section"
						label={ __( 'Included sections', 'burst-statistics' ) }
						options={ Object.fromEntries( idea.outline.map( ( section, idx ) => [ String( idx ), section.heading ]) ) }
						value={ selectedSections }
						onChange={ setSelectedSections }
					/>
				</div>
				<p className="text-xs text-text-gray">
					{ sprintf(

						/* translators: 1: number of selected sections, 2: total number of sections. */
						__( '%1$d of %2$d sections selected. Untick a section to leave it out of the draft.', 'burst-statistics' ),
						selectedSections.length,
						idea.outline.length
					) }
				</p>
			</div>

			{ /* Author Instructions for Connected AI */ }
			<div className="flex flex-col gap-2 border-t border-gray-200 pt-6">
				<label className="font-semibold text-text-black block text-sm">
					{ __( 'Instructions for the full draft (optional)', 'burst-statistics' ) }
				</label>
				<p className="text-xs text-text-gray">
					{ __( 'Sent to your AI provider with the title and sections. Not used for an outline.', 'burst-statistics' ) }
				</p>
				<textarea
					value={ instructions }
					onChange={ ( e ) => setInstructions( e.target.value ) }
					placeholder={ __( 'e.g. Focus on container soil mix, emphasize organic pest control...', 'burst-statistics' ) }
					rows={ 2 }
					className="w-full rounded-md border border-gray-400 bg-white p-2.5 text-xs text-text-black shadow-xs focus:border-primary focus:outline-hidden focus:ring-2 focus:ring-primary/20 placeholder:text-text-gray-light mt-1"
				/>
			</div>

			<p className="text-xs text-text-gray border-t border-gray-200 pt-4">
				{ __(
					'The draft is added to this post. An outline adds the headings; a full draft lets your AI provider write the text. Nothing is saved until you save the post.',
					'burst-statistics'
				) }
			</p>
		</EditorModal>
	);
};

export const CreateDraftModal: React.FC<CreateDraftModalProps> = ({
	idea,
	isOpen,
	onClose
}) => {
	if ( ! isOpen || ! idea ) {
		return null;
	}

	return <CreateDraftModalContent idea={ idea } isOpen={ isOpen } onClose={ onClose } />;
};
