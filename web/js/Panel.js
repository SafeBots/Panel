/**
 * Safebox Panel — client-side JavaScript
 */
(function (Q, $) {

"use strict";

var Panel = Q.Panel = Q.plugins.Panel = {

	/**
	 * Initialize the Panel UI
	 */
	init: function () {
		// Logout handler
		$('#Panel_logout').on('click', function (e) {
			e.preventDefault();
			Q.Users.logout({
				onSuccess: function () {
					window.location.reload();
				}
			});
		});

		// Auto-refresh overview stats every 30 seconds
		if ($('.Panel_stats').length) {
			Panel.startAutoRefresh();
		}

		// Confirmation on danger buttons
		$('.Panel_btn_danger').on('click', function (e) {
			if (!confirm('Are you sure?')) {
				e.preventDefault();
			}
		});

		// Form AJAX submission
		$('.Panel_form').on('submit', function (e) {
			e.preventDefault();
			var $form = $(this);
			var action = $form.attr('action');
			var data = {};
			$form.serializeArray().forEach(function (field) {
				data[field.name] = field.value;
			});

			Q.req(action, ['content'], function (err, response) {
				if (err) {
					alert(err.message || 'Request failed');
					return;
				}
				// Reload the current tab content
				window.location.reload();
			}, {
				method: 'POST',
				fields: data
			});
		});
	},

	/**
	 * Auto-refresh overview statistics
	 */
	startAutoRefresh: function () {
		setInterval(function () {
			Q.req('Panel/overview', ['content'], function (err, response) {
				if (err || !response || !response.slots) return;
				var $content = $('.Panel_content');
				if ($content.length && response.slots.content) {
					$content.html(response.slots.content);
				}
			});
		}, 30000);
	}
};

Q.page("Panel", function () {
	Panel.init();
	return function () {
		// cleanup
	};
});

})(Q, Q.jQuery);
