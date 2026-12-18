import { __ } from '@wordpress/i18n';
import FieldWrapper from '@/components/Fields/FieldWrapper';

/**
 * Explains when the year in review report goes out, in place of the
 * schedule: it has no content or schedule to choose.
 */
const YearInReviewReportInfo = () => (
	<FieldWrapper
		label={__( 'When it is sent', 'burst-statistics' )}
		inputId="report-year-in-review"
	>
		<p className="text-md text-text-gray">
			{__( 'Once a year, in January, as soon as your year in review is counted. The email links to the story, which the recipients can open without logging in for 30 days. Sales figures are never part of it.', 'burst-statistics' )}
		</p>
	</FieldWrapper>
);

export default YearInReviewReportInfo;
