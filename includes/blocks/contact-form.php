<?php
// The contact form and the details beside it. The form's LOGIC (validation, sending)
// is in includes/contact-handler.php, which hands its state over in $GLOBALS['enw_contact'];
// this template only draws it. All texts come from the block (edited in the builder).
$cs = (isset($GLOBALS['enw_contact']) && is_array($GLOBALS['enw_contact'])) ? $GLOBALS['enw_contact'] : [];
$cSubmitted = !empty($cs['submitted']);
$cErrors = (isset($cs['errors']) && is_array($cs['errors'])) ? $cs['errors'] : [];
$cValues = array_merge(
    ['name' => '', 'email' => '', 'phone' => '', 'subject' => '', 'message' => ''],
    (isset($cs['values']) && is_array($cs['values'])) ? $cs['values'] : []
);
$cLayout = enw_layout();
$cEmail = $cLayout['footer']['email'] !== '' ? $cLayout['footer']['email'] : $cLayout['contact_recipient'];
$cLocation = $cLayout['footer']['location'];
?>
<section class="band <?php echo enw_band($f['bg']); ?>"<?php echo enw_block_attrs($b); ?>>
  <div class="wrap split reveal">
    <div>
      <?php if ($cSubmitted): ?>
        <div class="mb-6 rounded-[2px] border border-[#B9DCBB] bg-[#E4F2E5] px-[18px] py-3.5 text-[.95rem] text-[#1E5A24]"><?php echo enw_rich($f['success']); ?></div>
      <?php elseif ($cErrors): ?>
        <div class="mb-6 rounded-[2px] border border-[#F1B4AB] bg-[#FBE4E1] px-[18px] py-3.5 text-[.95rem] text-[#8A1B0E]"><?php echo enw_rich(implode(' ', $cErrors)); ?></div>
      <?php endif; ?>

      <form action="<?php echo enw_attr(enw_page_url(enw_current_page_key())); ?>" method="post" novalidate>
        <div class="absolute -left-[9999px]" aria-hidden="true">
          <label for="website">Leave this field empty</label>
          <input type="text" id="website" name="website" tabindex="-1" autocomplete="off">
        </div>
        <div class="grid grid-cols-[1fr_1fr] gap-[18px] max-[620px]:grid-cols-[1fr]">
          <div class="field">
            <label for="name"><?php echo enw_rich($f['name_label']); ?></label>
            <input type="text" id="name" name="name" required value="<?php echo enw_attr($cValues['name']); ?>">
          </div>
          <div class="field">
            <label for="phone"><?php echo enw_rich($f['phone_label']); ?></label>
            <input type="tel" id="phone" name="phone" value="<?php echo enw_attr($cValues['phone']); ?>">
          </div>
          <div class="field col-span-full">
            <label for="email"><?php echo enw_rich($f['email_label']); ?></label>
            <input type="email" id="email" name="email" required value="<?php echo enw_attr($cValues['email']); ?>">
          </div>
          <div class="field col-span-full">
            <label for="subject"><?php echo enw_rich($f['subject_label']); ?></label>
            <input type="text" id="subject" name="subject" value="<?php echo enw_attr($cValues['subject']); ?>">
          </div>
          <div class="field col-span-full">
            <label for="message"><?php echo enw_rich($f['message_label']); ?></label>
            <textarea id="message" name="message" required><?php echo htmlspecialchars($cValues['message'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?></textarea>
          </div>
        </div>
        <p class="mt-1 text-[.8rem] text-ink-on-paper-dim"><?php echo enw_rich($f['required_note']); ?></p>
        <button type="submit" class="btn btn-primary"><?php echo enw_rich($f['submit']); ?></button>
      </form>
    </div>

    <?php if (!empty($f['show_info'])): ?>
    <div class="pt-1">
      <dl>
        <?php if ($cLocation !== ''): ?>
        <dt class="mt-6 font-display text-[.85rem] text-ink-on-paper first:mt-0"><?php echo enw_rich($f['info_location_label']); ?></dt>
        <dd class="ml-0 mt-1.5 mb-0 text-ink-on-paper-dim"><?php echo htmlspecialchars($cLocation, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?></dd>
        <?php endif; ?>
        <dt class="mt-6 font-display text-[.85rem] text-ink-on-paper first:mt-0"><?php echo enw_rich($f['info_email_label']); ?></dt>
        <dd class="ml-0 mt-1.5 mb-0 text-ink-on-paper-dim"><a href="mailto:<?php echo enw_attr($cEmail); ?>"><?php echo htmlspecialchars($cEmail, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?></a></dd>
      </dl>
    </div>
    <?php endif; ?>
  </div>
</section>
