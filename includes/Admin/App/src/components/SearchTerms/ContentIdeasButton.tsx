import { __ } from '@wordpress/i18n';
import Icon from '@/utils/Icon';
import { adminUrl } from '@/utils/adminUrl';

/**
 * Button that opens a new post with the Content ideas sidebar.
 *
 * Hidden for share viewers and inside a MainWP dashboard, where a link into
 * this site's wp-admin does not work.
 *
 * @return {JSX.Element|null} The button, or null when the viewer cannot write posts here.
 */
const ContentIdeasButton = () => {
	if ( ! window.burst_settings?.can_edit_posts ) {
		return null;
	}

	return (
		<a
			href={ adminUrl( 'post-new.php?burst_open_content_ideas=1' ) }
			className="inline-flex items-center gap-1.5 rounded-md bg-blue-600 px-2.5 py-1 text-xs font-medium text-white hover:bg-blue-700 shadow-sm transition-colors"
		>
			<Icon name="sparkles" size={ 13 } color="white" />
			{ __( 'Content ideas', 'burst-statistics' ) }
		</a>
	);
};

export default ContentIdeasButton;
