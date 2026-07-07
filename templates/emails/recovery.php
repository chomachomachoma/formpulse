<?php
/**
 * Recovery email template.
 *
 * @package FormPulse
 *
 * @var string $form_title   Title of the abandoned form.
 * @var string $recovery_url Tokenized URL that repopulates the form.
 * @var string $site_name    Site name.
 */

if ( ! defined( 'WPINC' ) ) {
	die;
}
?>
<!DOCTYPE html>
<html>
<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title><?php echo esc_html( $form_title ); ?></title>
</head>
<body style="margin:0;padding:0;background:#f0f0f1;font-family:-apple-system,Segoe UI,Roboto,Helvetica,Arial,sans-serif;color:#1d2327;">
	<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f0f0f1;padding:24px 0;">
		<tr>
			<td align="center">
				<table role="presentation" width="560" cellpadding="0" cellspacing="0" style="max-width:560px;background:#ffffff;border-radius:8px;overflow:hidden;border:1px solid #dcdcde;">
					<tr>
						<td style="padding:28px 32px 8px;">
							<h1 style="margin:0;font-size:20px;color:#1d2327;">
								<?php esc_html_e( 'Finish where you left off', 'formpulse' ); ?>
							</h1>
						</td>
					</tr>
					<tr>
						<td style="padding:8px 32px 20px;font-size:15px;line-height:1.6;color:#3c434a;">
							<p style="margin:0 0 16px;">
								<?php
								printf(
									/* translators: %s: form title */
									esc_html__( 'It looks like you started filling out %s but didn\'t finish. Your progress is saved — pick up right where you stopped.', 'formpulse' ),
									'<strong>' . esc_html( $form_title ) . '</strong>'
								);
								?>
							</p>
							<p style="margin:0 0 28px;text-align:center;">
								<a href="<?php echo esc_url( $recovery_url ); ?>"
									style="display:inline-block;background:#2271b1;color:#ffffff;text-decoration:none;padding:12px 28px;border-radius:4px;font-weight:600;font-size:15px;">
									<?php esc_html_e( 'Continue My Submission', 'formpulse' ); ?>
								</a>
							</p>
							<p style="margin:0;font-size:12px;color:#787c82;">
								<?php esc_html_e( 'If the button does not work, copy and paste this link into your browser:', 'formpulse' ); ?><br>
								<a href="<?php echo esc_url( $recovery_url ); ?>" style="color:#2271b1;word-break:break-all;">
									<?php echo esc_html( $recovery_url ); ?>
								</a>
							</p>
						</td>
					</tr>
					<tr>
						<td style="padding:16px 32px;background:#f6f7f7;font-size:12px;color:#787c82;">
							<?php echo esc_html( $site_name ); ?>
						</td>
					</tr>
				</table>
			</td>
		</tr>
	</table>
</body>
</html>
