import { __ } from '@wordpress/i18n';
import ButtonInput from '@/components/Inputs/ButtonInput';
import Icon from '@/utils/Icon';
import type { AICrawlerLogUploadProgress, AICrawlerLogUploadResult } from '@/hooks/useAICrawlerData';
import AICrawlerUploadSummary from '@/components/Sources/AICrawlerUploadSummary';
import AICrawlerUploadProgressLabel from '@/components/Sources/AICrawlerUploadProgressLabel';

interface AICrawlerLogUploadBoxProps {
	uploadResult: AICrawlerLogUploadResult | null;
	uploadError: string | null;
	isUploadingLog: boolean;
	logUploadProgress: AICrawlerLogUploadProgress | null;
	onUpload: ( file: File ) => void;
	onFinish: () => void;
}

/**
 * Upload control for a server access log (.log or .gz), with the result of the
 * last upload. Used where direct log access is not available, and where a
 * tested path turns out to be a compressed archive that can only be uploaded.
 *
 * @param props                   Component props.
 * @param props.uploadResult      Result of a finished upload, or null.
 * @param props.uploadError       Error of the last upload, or null.
 * @param props.isUploadingLog    Whether an upload is running.
 * @param props.logUploadProgress Progress of the running upload, or null.
 * @param props.onUpload          Starts the upload of the picked file.
 * @param props.onFinish          Closes the wizard after a successful upload.
 * @return Upload box.
 */
const AICrawlerLogUploadBox = ({ uploadResult, uploadError, isUploadingLog, logUploadProgress, onUpload, onFinish }: AICrawlerLogUploadBoxProps ) => (
	<div className="flex flex-col gap-3 rounded-lg border border-dashed border-gray-300 bg-gray-50/70 p-4">
		<div className="flex flex-col gap-1">
			<span className="text-xs font-semibold text-text-black">
				{ __( 'AI crawler audit: Upload a server log', 'burst-statistics' ) }
			</span>
			<p className="text-xs text-text-gray">
				{ __( 'Download your access log (.log or .gz) from your hosting control panel (such as cPanel or Plesk) and upload it here. Burst aggregates bot requests and immediately deletes the raw log file.', 'burst-statistics' ) }
			</p>
		</div>

		{ uploadResult ? (
			<div className="flex flex-col gap-2 rounded border border-green-200 bg-green-50 p-3 text-xs text-green-900">
				<div className="flex items-center gap-2 font-semibold">
					<Icon name="circle-check" size={ 16 } className="text-green-700 shrink-0" />
					<span>{ __( 'Log parsed successfully!', 'burst-statistics' ) }</span>
				</div>
				<AICrawlerUploadSummary result={ uploadResult } />
				<div className="pt-1">
					<ButtonInput
						btnVariant="primary"
						size="sm"
						onClick={ onFinish }
					>
						{ __( 'View in dashboard', 'burst-statistics' ) }
					</ButtonInput>
				</div>
			</div>
		) : (
			<div className="flex flex-wrap items-center gap-3">
				<label className="cursor-pointer">
					<input
						type="file"
						accept=".log,.txt,.gz"
						disabled={ isUploadingLog }
						onChange={ ( e ) => {
							const file = e.target.files?.[0];

							// Cleared, so picking the same file again to continue its upload fires a change.
							e.target.value = '';
							if ( file ) {
								onUpload( file );
							}
						} }
						className="sr-only"
					/>
					<span className="inline-flex items-center justify-center rounded-md border border-gray-300 bg-white px-3 py-1.5 text-xs font-medium text-text-black shadow-xs hover:bg-gray-50">
						{ isUploadingLog ? <AICrawlerUploadProgressLabel progress={ logUploadProgress } /> : __( 'Upload a server log', 'burst-statistics' ) }
					</span>
				</label>
				<span className="text-xs text-text-gray-light">
					{ __( 'Accepts .log and .gz files', 'burst-statistics' ) }
				</span>
			</div>
		) }

		{ Boolean( uploadError ) && (
			<p className="text-xs text-red-600 font-medium">
				{ uploadError }
			</p>
		) }
	</div>
);

export default AICrawlerLogUploadBox;
