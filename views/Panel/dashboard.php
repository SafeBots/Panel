<div id="dashboard">
	<div class="Panel_dashboard_header">
		<h1 class="Panel_dashboard_logo">Safebox Panel</h1>
	</div>

	<?php echo Q::tool('Q/tabs', array(
		'vertical' => !$isMobile and Q_Config::get('Q', 'response', 'layout', 'sidebar', true),
		'overflow' => array(
			'content' => '{{text}}',
			'defaultHtml' => 'Menu'
		),
		'compact' => $isMobile,
		'tabs' => $tabs,
		'urls' => $urls
	))?>

	<div id="dashboard_user">
		<?php echo Q::tool('Users/status') ?>
	</div>
</div>
