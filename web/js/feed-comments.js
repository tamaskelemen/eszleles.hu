/**
 * The comment box of the news feed (views/news/_comments.php): sends the comment without leaving the page and puts
 * the box returned by the server in its place. Enter sends, Shift+Enter starts a new line. The boxes of the later
 * batches arrive with them, so the events are delegated.
 */
(function feedComments($) {
    function grow(input) {
        input.style.height = 'auto';
        input.style.height = input.scrollHeight + 'px';
    }

    $(document).on('input', '.feed-comments__input', function () {
        grow(this);
    });

    $(document).on('keydown', '.feed-comments__input', function (event) {
        if (event.key === 'Enter' && !event.shiftKey && !event.isComposing) {
            event.preventDefault();
            $(this).closest('form').trigger('submit');
        }
    });

    $(document).on('submit', '.feed-comments__form', function (event) {
        event.preventDefault();

        let form = $(this);
        let input = form.find('.feed-comments__input');
        let button = form.find('.feed-comments__send');
        let error = form.find('.feed-comments__error');

        if ($.trim(input.val()) === '' || form.data('sending')) {
            return;
        }

        form.data('sending', true);
        button.prop('disabled', true);
        error.prop('hidden', true);

        $.ajax({
            url: form.attr('action'),
            method: 'POST',
            data: form.serialize(),
            dataType: 'json'
        }).done(function (response) {
            let box = $(response.html);
            form.closest('.feed-comments').replaceWith(box);
            box.find('.feed-comments__input').trigger('focus');
        }).fail(function (xhr) {
            let message = xhr.responseJSON && xhr.responseJSON.error
                ? xhr.responseJSON.error
                : 'A hozzászólás elküldése nem sikerült, próbáld újra.';
            error.text(message).prop('hidden', false);
            form.data('sending', false);
            button.prop('disabled', false);
        });
    });
})(jQuery);
