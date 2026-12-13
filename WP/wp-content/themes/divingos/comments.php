<?php
defined('ABSPATH') || exit;

if (post_password_required()) {
    return;
}
?>
<section id="comments" class="comments-area">
  <?php if (have_comments()) : ?>
    <h2>
      <?php
      $count = (int) get_comments_number();
      printf(esc_html(_n('%d comment', '%d comments', $count, 'divingos')), $count);
      ?>
    </h2>
    <ol class="comment-list">
      <?php wp_list_comments(['style' => 'ol', 'short_ping' => true, 'avatar_size' => 36]); ?>
    </ol>
    <?php the_comments_pagination(); ?>
  <?php endif; ?>

  <?php if (!comments_open() && get_comments_number()) : ?>
    <p class="muted"><?php esc_html_e('Comments are closed.', 'divingos'); ?></p>
  <?php endif; ?>

  <?php
  comment_form([
      'class_submit' => 'btn btn-primary',
      'title_reply_before' => '<h3 id="reply-title" class="comment-reply-title">',
      'title_reply_after' => '</h3>',
  ]);
  ?>
</section>
