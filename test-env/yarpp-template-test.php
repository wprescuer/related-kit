<?php
/*
YARPP Template: Test list with scores
Description: Test template using the YARPP loop and the_score().
*/
?>
<h3 class="tpl-head">Test template</h3>
<?php if ( have_posts() ) : ?>
<ul class="tpl-list">
<?php while ( have_posts() ) : the_post(); ?>
<li><a href="<?php the_permalink(); ?>"><?php the_title(); ?></a> <span class="tpl-score"><?php the_score(); ?></span> <span class="tpl-ref"><?php echo (int) $reference_ID; ?></span></li>
<?php endwhile; ?>
</ul>
<?php else : ?>
<p class="tpl-none">Nothing related.</p>
<?php endif; ?>
