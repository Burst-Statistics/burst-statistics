import { Component, type ReactNode } from 'react';

interface CampaignLazyErrorBoundaryProps {
	children: ReactNode;
	fallback?: ReactNode;
}

interface CampaignLazyErrorBoundaryState {
	hasError: boolean;
}

/**
 * Lightweight error boundary protecting lazy-loaded Campaign Builder chunks
 * without adding heavy dashboard dependencies to the Gutenberg or Posts bundles.
 */
export class CampaignLazyErrorBoundary extends Component<CampaignLazyErrorBoundaryProps, CampaignLazyErrorBoundaryState> {
	constructor( props: CampaignLazyErrorBoundaryProps ) {
		super( props );
		this.state = { hasError: false };
	}

	static getDerivedStateFromError(): CampaignLazyErrorBoundaryState {
		return { hasError: true };
	}

	componentDidCatch(): void {

		// Intentionally empty: fallback state handles lazy chunk errors cleanly.
	}

	render(): ReactNode {
		if ( this.state.hasError ) {
			return this.props.fallback ?? null;
		}
		return this.props.children;
	}
}
