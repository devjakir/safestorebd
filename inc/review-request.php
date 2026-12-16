<?php
/**
 * Review request email.
 *
 * A few days after an order is marked Completed (= delivered), the customer
 * gets ONE email with a "Write a review" button for each product in the order.
 * Reviews feed the ★ rating in Product schema (rich results) and social proof
 * on the product page.
 *
 *  - Sent once per order (order meta _sft_review_request_sent).
 *  - Skipped when the order has no valid email, is no longer Completed
 *    (refunded / cancelled / returned), or the customer has already reviewed
 *    every product in it.
 *  - Delay: 4 days, filter `safestore_review_request_delay_days`.
 *  - OFF by default until the shop owner decides. Turn on:
 *    add_filter( 'safestore_review_request_enabled', '__return_true' );
 *  - Uses Action Scheduler (bundled with WooCommerce), group "safestore".
 *
 * @package safestore-minimal
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function safestore_review_request_enabled() {
	return (bool) apply_filters( 'safestore_review_request_enabled', false );
}

/**
 * Schedule the email when an order becomes Completed.
 *
 * @param int $order_id Order ID.
 */
function safestore_review_request_schedule( $order_id ) {
	if ( ! safestore_review_request_enabled() || ! function_exists( 'as_schedule_single_action' ) ) {
		return;
	}

	$order = wc_get_order( $order_id );
	if ( ! $order || ! is_email( $order->get_billing_email() ) ) {
		return;
	}
	if ( $order->get_meta( '_sft_review_request_sent' ) || $order->get_meta( '_sft_review_request_scheduled' ) ) {
		return;
	}

	$days = max( 1, (int) apply_filters( 'safestore_review_request_delay_days', 4, $order ) );
	as_schedule_single_action( time() + $days * DAY_IN_SECONDS, 'safestore_send_review_request', array( (int) $order_id ), 'safestore' );

	$order->update_meta_data( '_sft_review_request_scheduled', time() );
	$order->save();
}
add_action( 'woocommerce_order_status_completed', 'safestore_review_request_schedule', 20 );

/**
 * Products in the order the customer has not reviewed yet.
 *
 * @param WC_Order $order Order.
 * @return WC_Product[] Parent products keyed by ID.
 */
function safestore_review_request_products( $order ) {
	$email    = $order->get_billing_email();
	$products = array();

	foreach ( $order->get_items() as $item ) {
		if ( ! $item instanceof WC_Order_Item_Product ) {
			continue;
		}
		$product_id = (int) $item->get_product_id(); // Parent ID for variations.
		if ( $product_id <= 0 || isset( $products[ $product_id ] ) ) {
			continue;
		}
		$product = wc_get_product( $product_id );
		if ( ! $product || 'publish' !== $product->get_status() || ! $product->get_reviews_allowed() ) {
			continue;
		}

		$already = get_comments(
			array(
				'post_id'      => $product_id,
				'author_email' => $email,
				'type__in'     => array( 'review', 'comment' ),
				'count'        => true,
				'status'       => 'all',
			)
		);
		if ( $already ) {
			continue;
		}

		$products[ $product_id ] = $product;
	}

	return $products;
}

/**
 * Action Scheduler callback.
 *
 * @param int $order_id Order ID.
 */
function safestore_send_review_request( $order_id ) {
	if ( ! safestore_review_request_enabled() ) {
		return;
	}

	$order = wc_get_order( $order_id );
	if ( ! $order || $order->get_meta( '_sft_review_request_sent' ) ) {
		return;
	}
	if ( 'completed' !== $order->get_status() || ! is_email( $order->get_billing_email() ) ) {
		return;
	}

	$products = safestore_review_request_products( $order );
	if ( empty( $products ) ) {
		$order->update_meta_data( '_sft_review_request_sent', 'skipped' );
		$order->save();
		return;
	}

	$mailer  = WC()->mailer();
	$name    = trim( $order->get_billing_first_name() );
	$subject = sprintf(
		/* translators: %s: site name. */
		__( 'How was your order? A quick review helps other buyers — %s', 'safestore-minimal' ),
		wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES )
	);
	$heading = __( 'How do you like your safety gear?', 'safestore-minimal' );

	ob_start();
	?>
	<p><?php echo esc_html( $name ? sprintf( /* translators: %s: first name. */ __( 'Hi %s,', 'safestore-minimal' ), $name ) : __( 'Hi,', 'safestore-minimal' ) ); ?></p>
	<p><?php esc_html_e( 'Thank you for buying from SafeStoreBD. If the product reached you in good shape, please take one minute to rate it. Your honest review helps other workers and companies in Bangladesh choose the right safety gear.', 'safestore-minimal' ); ?></p>
	<p>আপনার মতামত অন্য ক্রেতাদের সঠিক পণ্য বেছে নিতে সাহায্য করে — এক মিনিটে একটা রিভিউ দিন। পণ্যের ছবি দিলে আরও ভালো।</p>
	<table cellspacing="0" cellpadding="0" border="0" style="width:100%;margin:16px 0;">
		<?php foreach ( $products as $product ) : ?>
			<?php
			$url   = add_query_arg(
				array(
					'utm_source'   => 'review_request',
					'utm_medium'   => 'email',
					'utm_campaign' => 'review_request',
				),
				get_permalink( $product->get_id() )
			) . '#reviews';
			$image = wp_get_attachment_image_url( $product->get_image_id(), 'thumbnail' );
			?>
			<tr>
				<td style="padding:10px 0;border-bottom:1px solid #e5e7eb;width:72px;vertical-align:middle;">
					<?php if ( $image ) : ?>
						<img src="<?php echo esc_url( $image ); ?>" width="60" height="60" alt="" style="display:block;border-radius:6px;">
					<?php endif; ?>
				</td>
				<td style="padding:10px 12px;border-bottom:1px solid #e5e7eb;vertical-align:middle;">
					<strong><?php echo esc_html( $product->get_name() ); ?></strong>
				</td>
				<td style="padding:10px 0;border-bottom:1px solid #e5e7eb;text-align:right;vertical-align:middle;white-space:nowrap;">
					<a href="<?php echo esc_url( $url ); ?>" style="display:inline-block;padding:9px 14px;background:#d93916;color:#ffffff;border-radius:6px;text-decoration:none;font-weight:600;">
						<?php esc_html_e( 'Write a review', 'safestore-minimal' ); ?>
					</a>
				</td>
			</tr>
		<?php endforeach; ?>
	</table>
	<p><?php esc_html_e( 'Something wrong with your order? Just reply to this email or message us on WhatsApp and we will sort it out.', 'safestore-minimal' ); ?></p>
	<p style="color:#6b7280;font-size:12px;"><?php esc_html_e( 'This is a one-time email about your recent order.', 'safestore-minimal' ); ?></p>
	<?php
	$body = $mailer->wrap_message( $heading, (string) ob_get_clean() );

	$sent = $mailer->send( $order->get_billing_email(), $subject, $body, "Content-Type: text/html\r\n" );

	$order->update_meta_data( '_sft_review_request_sent', $sent ? time() : 'failed' );
	$order->save();
	if ( $sent ) {
		$order->add_order_note( __( 'Review request email sent to the customer.', 'safestore-minimal' ) );
	}
}
add_action( 'safestore_send_review_request', 'safestore_send_review_request' );
