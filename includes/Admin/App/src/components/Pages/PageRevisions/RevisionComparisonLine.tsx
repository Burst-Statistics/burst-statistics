import React from 'react';

export type ComparisonTrend = 'up' | 'down' | 'none';

interface RevisionComparisonLineProps {
	label: string;
	before: string;
	after: string;
	trend?: ComparisonTrend;
}

const TREND_CLASSES: Record<ComparisonTrend, string> = {
	up: 'text-green-600',
	down: 'text-red-500',
	none: 'text-text-gray'
};

/**
 * Get the trend between two values. Only a change gets a colour.
 *
 * @param {number} before - Value before the edit.
 * @param {number} after - Value after the edit.
 * @return {ComparisonTrend} 'up', 'down' or 'none' when equal.
 */
export function getComparisonTrend( before: number, after: number ): ComparisonTrend {
	if ( after > before ) {
		return 'up';
	}
	return after < before ? 'down' : 'none';
}

/**
 * One before → after line of the revision list.
 *
 * @param {RevisionComparisonLineProps} props - Label, formatted values and trend.
 * @return {JSX.Element} The line.
 */
const RevisionComparisonLine: React.FC<RevisionComparisonLineProps> = ({
	label,
	before,
	after,
	trend = 'none'
}) => (
	<p className="m-0 text-xs text-text-gray mt-0.5">
		{label}
		{' '}
		{before}
		{' → '}
		<span className={`font-semibold ${ TREND_CLASSES[ trend ] }`}>{after}</span>
	</p>
);

export default RevisionComparisonLine;
