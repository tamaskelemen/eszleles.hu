/**
 * The like ("Tetszik") buttons (views/_common-items/_like.php): sends the wanted state to the server and puts the
 * returned button in its place. The buttons of the later batches of the endless lists arrive with them, so the event
 * is delegated. yii.js adds the CSRF token to the request.
 */
(function likes($) {
    $(document).on('click', '.like-button[data-like-url]', function () {
        let button = $(this);

        if (button.data('sending')) {
            return;
        }
        button.data('sending', true).prop('disabled', true);

        $.ajax({
            url: button.data('like-url'),
            method: 'POST',
            data: {column: button.data('column'), id: button.data('id'), like: button.data('like')},
            dataType: 'json'
        }).done(function (response) {
            let fresh = $(response.html);
            button.replaceWith(fresh);
            fresh.trigger('focus');
        }).fail(function () {
            button.data('sending', false).prop('disabled', false);
            button.attr('title', 'Nem sikerült, próbáld újra.');
        });
    });
})(jQuery);
