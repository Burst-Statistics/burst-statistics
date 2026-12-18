<?php
namespace Burst\Admin\Year_In_Review;

defined( 'ABSPATH' ) || exit;

/**
 * Thrown by a year in review section when one of its queries failed or timed
 * out. A failed query returns the same empty result as a year without data, so
 * the builder must not store it: it retries the section on a later run.
 */
final class Year_In_Review_Query_Failed extends \RuntimeException {
}
