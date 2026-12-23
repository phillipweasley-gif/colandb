/* Venue edit screen (1.60.0): pick the outside / inside photo from the media library. */
(function ($) {
	'use strict';
	$(document).on('click', '.cec-venue-photo-pick', function (e) {
		e.preventDefault();
		var $row = $(this).closest('.cec-venue-photo');
		var frame = wp.media({
			title: (window.cecVenuePhotos || {}).title || 'Choose photo',
			button: { text: (window.cecVenuePhotos || {}).button || 'Use this photo' },
			library: { type: 'image' },
			multiple: false
		});
		frame.on('select', function () {
			var a = frame.state().get('selection').first().toJSON();
			var src = (a.sizes && a.sizes.medium) ? a.sizes.medium.url : a.url;
			$row.find('input[type=hidden]').val(a.id);
			$row.find('.cec-venue-photo-preview').empty().append($('<img>').attr({ src: src, alt: '' }).css({ maxWidth: '240px', height: 'auto' }));
			$row.find('.cec-venue-photo-remove').prop('hidden', false);
		});
		frame.open();
	});
	$(document).on('click', '.cec-venue-photo-remove', function (e) {
		e.preventDefault();
		var $row = $(this).closest('.cec-venue-photo');
		$row.find('input[type=hidden]').val('');
		$row.find('.cec-venue-photo-preview').empty();
		$(this).prop('hidden', true);
	});
})(jQuery);
