<?php
use Enwires\Render\View;
$cs = View::ctx('contact') ?? [];
$sent = !empty($cs['submitted']);
$errors = (array) ($cs['errors'] ?? []);
$site = View::ctx('site'); $pageKey = View::ctx('pageKey'); $lang = View::ctx('lang');
?>
<section class="band <?= enw_band($f['bg']) ?>"<?= enw_block_attrs($b) ?>>
  <div class="wrap split reveal">
    <div>
      <div data-enw-form-status role="status" aria-live="polite">
      <?php if ($sent): ?>
        <div class="mb-6 rounded-[2px] border border-[#B9DCBB] bg-[#E4F2E5] px-[18px] py-3.5 text-[.95rem] text-[#1E5A24]"><?= enw_rich($f['success']) ?></div>
      <?php elseif ($errors): ?>
        <div class="mb-6 rounded-[2px] border border-[#F1B4AB] bg-[#FBE4E1] px-[18px] py-3.5 text-[.95rem] text-[#8A1B0E]"><?php foreach ($errors as $k): echo enw_rich($f['error_' . $k] ?? ''), ' '; endforeach; ?></div>
      <?php endif; ?>
      </div>
      <form action="/api/contact" method="post" novalidate data-enw-contact>
        <input type="hidden" name="page" value="<?= enw_e($pageKey) ?>">
        <input type="hidden" name="lang" value="<?= enw_e($lang) ?>">
        <input type="hidden" name="token" value="" data-enw-token>
        <div class="absolute -left-[9999px]" aria-hidden="true">
          <label for="website">Leave this field empty</label>
          <input type="text" id="website" name="website" tabindex="-1" autocomplete="off">
        </div>
        <div class="grid grid-cols-[1fr_1fr] gap-[18px] max-[620px]:grid-cols-[1fr]">
          <div class="field"><label for="name"><?= enw_rich($f['name_label']) ?></label><input type="text" id="name" name="name" required autocomplete="name"></div>
          <div class="field"><label for="phone"><?= enw_rich($f['phone_label']) ?></label><input type="tel" id="phone" name="phone" autocomplete="tel"></div>
          <div class="field col-span-full"><label for="email"><?= enw_rich($f['email_label']) ?></label><input type="email" id="email" name="email" required autocomplete="email"></div>
          <div class="field col-span-full"><label for="subject"><?= enw_rich($f['subject_label']) ?></label><input type="text" id="subject" name="subject"></div>
          <div class="field col-span-full"><label for="message"><?= enw_rich($f['message_label']) ?></label><textarea id="message" name="message" required></textarea></div>
        </div>
        <p class="mt-1 text-[.8rem] text-ink-on-paper-dim"><?= enw_rich($f['required_note']) ?></p>
        <button type="submit" class="btn btn-primary"><?= enw_rich($f['submit']) ?></button>
      </form>
    </div>
    <?php if (!empty($f['show_info'])): ?>
    <div class="pt-1">
      <dl>
        <?php if ($site['location'] !== ''): ?>
        <dt class="mt-6 font-display text-[.85rem] text-ink-on-paper first:mt-0"><?= enw_rich($f['info_location_label']) ?></dt>
        <dd class="ml-0 mt-1.5 mb-0 text-ink-on-paper-dim"><?= enw_e($site['location']) ?></dd>
        <?php endif; ?>
        <dt class="mt-6 font-display text-[.85rem] text-ink-on-paper first:mt-0"><?= enw_rich($f['info_email_label']) ?></dt>
        <dd class="ml-0 mt-1.5 mb-0 text-ink-on-paper-dim"><a href="mailto:<?= enw_e($site['email']) ?>"><?= enw_e($site['email']) ?></a></dd>
      </dl>
    </div>
    <?php endif; ?>
  </div>
</section>
