import React from 'react';
import { Formats } from '@/components/Reporting/ReportWizard/Formats';
import { Schedule } from '../Schedule';
import YearInReviewReportInfo from '../YearInReviewReportInfo';
import { useWizardStore } from '@/store/reports/useWizardStore';

/**
 * Step 1: Create - Report format selection.
 */
export const StepCreate: React.FC = () => {
	const format = useWizardStore( ( state ) => state.wizard.format );
	return (
		<>
			<Formats />
			{'year_in_review' === format ? <YearInReviewReportInfo /> : <Schedule />}
		</>
	);
};
