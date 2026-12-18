import { ChangeEvent, useRef, useState } from 'react';
import { __ } from '@wordpress/i18n';
import ButtonInput from '@/components/Inputs/ButtonInput';
import TextAreaInput from '@/components/Inputs/TextAreaInput';
import Icon from '@/utils/Icon';
import {
	readServiceAccountJsonFile,
	SEARCH_CONSOLE_SERVICE_ACCOUNT_GUIDE_URL,
	validateServiceAccountJson
} from '@/utils/searchConsoleMessages';

interface ServiceAccountPanelProps {
	disabled: boolean;
	isSaving: boolean;
	error: string | null;
	onClearError: () => void;
	onSubmit: ( credentialsJson: string ) => Promise<boolean>;
}

/**
 * Collapsible "Advanced" section in the Connect modal for connecting with a
 * Google Cloud service account JSON key instead of OAuth.
 *
 * @param props Component props.
 * @return Service account fallback controls.
 */
// fallow-ignore-next-line complexity -- Collapsible form managing file upload, textarea state, and validation errors.
const ServiceAccountPanel = ({
	disabled,
	isSaving,
	error,
	onClearError,
	onSubmit
}: ServiceAccountPanelProps ) => {
	const [ isOpen, setIsOpen ] = useState( false );
	const [ credentialsJson, setCredentialsJson ] = useState( '' );
	const [ fileName, setFileName ] = useState<string | null>( null );
	const [ localError, setLocalError ] = useState<string | null>( null );
	const fileInputRef = useRef<HTMLInputElement | null>( null );

	const displayError = localError || error;
	const inputsDisabled = disabled || isSaving;

	const resetErrors = () => {
		setLocalError( null );
		onClearError();
	};

	const handleJsonChange = ( value: string ) => {
		setCredentialsJson( value );
		resetErrors();
	};

	const handleFileChange = async( event: ChangeEvent<HTMLInputElement> ) => {
		const file = event.target.files?.[0];
		event.target.value = '';
		if ( ! file ) {
			return;
		}

		resetErrors();
		const result = await readServiceAccountJsonFile( file );
		if ( result.error ) {
			setFileName( null );
			setLocalError( result.error );
			return;
		}

		setFileName( file.name );
		setCredentialsJson( result.contents ?? '' );
	};

	const handleSubmit = async() => {
		const validationError = validateServiceAccountJson( credentialsJson );
		if ( validationError ) {
			setLocalError( validationError );
			return;
		}

		setLocalError( null );
		if ( await onSubmit( credentialsJson ) ) {
			setCredentialsJson( '' );
			setFileName( null );
		}
	};

	return (
		<div className="border-t border-gray-200 pt-3 flex flex-col gap-3">
			<button
				type="button"
				aria-expanded={ isOpen }
				onClick={ () => setIsOpen( ( prev ) => ! prev ) }
				className="inline-flex items-center gap-1.5 text-xs font-medium text-text-gray hover:text-text-black cursor-pointer self-start focus:outline-hidden"
			>
				<Icon name={ isOpen ? 'chevron-down' : 'chevron-right' } size={ 14 } />
				<span>{ __( 'Advanced', 'burst-statistics' ) }</span>
			</button>

			{ isOpen && (
				<div className="rounded-md border border-gray-200 bg-gray-50 p-3 flex flex-col gap-3">
					<p className="text-xs text-text-gray leading-relaxed">
						{ __( 'Connect using a Google Cloud service account JSON key to avoid per-account OAuth limits. Add the service account email as a user on your Search Console property first.', 'burst-statistics' ) }
						{ ' ' }
						<a
							href={ SEARCH_CONSOLE_SERVICE_ACCOUNT_GUIDE_URL }
							target="_blank"
							rel="noopener noreferrer"
							className="text-primary hover:underline"
						>
							{ __( 'Service account setup guide', 'burst-statistics' ) }
						</a>
					</p>

					<div className="flex flex-wrap items-center gap-2">
						<input
							ref={ fileInputRef }
							type="file"
							accept=".json,application/json"
							data-testid="gsc-sa-file-input"
							className="sr-only"
							disabled={ inputsDisabled }
							onChange={ handleFileChange }
						/>
						<ButtonInput
							btnVariant="tertiary"
							size="sm"
							disabled={ inputsDisabled }
							onClick={ () => fileInputRef.current?.click() }
						>
							{ __( 'Upload JSON file', 'burst-statistics' ) }
						</ButtonInput>
						{ fileName && (
							<span className="text-xs text-text-gray truncate max-w-48">
								{ fileName }
							</span>
						) }
					</div>

					<div className="flex flex-col gap-1">
						<label htmlFor="burst-gsc-service-account-json" className="text-xs font-medium text-text-black">
							{ __( 'Service account JSON', 'burst-statistics' ) }
						</label>
						<TextAreaInput
							id="burst-gsc-service-account-json"
							rows={ 4 }
							disabled={ inputsDisabled }
							value={ credentialsJson }
							onChange={ ( e ) => handleJsonChange( e.target.value ) }
							placeholder={ '{ "type": "service_account", "client_email": "...", "private_key": "..." }' }
							className="bg-white font-mono text-xs"
						/>
					</div>

					{ displayError && ! isSaving && (
						<p className="text-sm text-red" role="alert">
							{ displayError }
						</p>
					) }

					<div className="flex justify-end">
						<ButtonInput
							btnVariant="secondary"
							size="sm"
							disabled={ inputsDisabled || 0 === credentialsJson.trim().length }
							onClick={ handleSubmit }
						>
							{ isSaving ? __( 'Connecting…', 'burst-statistics' ) : __( 'Connect with service account', 'burst-statistics' ) }
						</ButtonInput>
					</div>
				</div>
			) }
		</div>
	);
};

export default ServiceAccountPanel;
