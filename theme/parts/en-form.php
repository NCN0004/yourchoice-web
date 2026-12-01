<?php /* English quote form (used on all /en/ pages). */ ?>
<section id="quote" class="yc-enq">
 <div class="yc-enq-txt">
  <span class="yc-enq-k">FREE QUOTE · REPLY IN ENGLISH</span>
  <h2>Send us your document, get a price within 24 hours</h2>
  <p>No obligation. Our project manager Janka replies in English on working days, usually within a few hours.</p>
  <ul><li>files encrypted in transit and deleted within 90 days</li><li>NDA on request</li><li>monthly invoicing for regular clients</li></ul>
  <p class="yc-enq-alt">Prefer to call? <a href="tel:+421915343261">+421 915 343 261</a> · <a href="mailto:<?php echo esc_attr(yc_email()); ?>"><?php echo esc_html(yc_email()); ?></a></p>
 </div>
 <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" enctype="multipart/form-data" data-yc-form="en" aria-label="Quote request" class="yc-enq-form">
  <input type="hidden" name="action" value="yc_form"><input type="hidden" name="yc_kind" value="en"><input type="hidden" name="yc_js" value="">
  <input type="text" name="yc_web" value="" tabindex="-1" autocomplete="off" aria-hidden="true" style="position:absolute;left:-9999px;width:1px;height:1px">
  <label>Business e-mail<input name="email" type="email" required placeholder="name@company.com"></label>
  <label><span class="yc-lt">Company <em>(optional)</em></span><input name="firma" type="text" placeholder="Company name"></label>
  <label>Languages<input name="jazyk" type="text" placeholder="e.g. Slovak → English"></label>
  <label>Document
   <span class="yc-enq-file">Drop a file here or click to choose<input name="subory[]" type="file" multiple></span></label>
  <label><span class="yc-lt">Message <em>(optional)</em></span><textarea name="sprava" rows="3" placeholder="Deadline, certified translation needed, etc."></textarea></label>
  <button type="submit">Send and get a quote within 24 h</button>
 </form>
</section>
