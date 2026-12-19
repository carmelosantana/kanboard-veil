<?php
use Kanboard\Plugin\Veil\Core\Masker;
use Kanboard\Plugin\Veil\Model\VeilSettings;

$on = $settings['enabled'];
$categories = [
    'people' => [t('People'), t('Names, usernames and emails of users')],
    'projects' => [t('Projects'), t('Project names')],
    'contact' => [t('Contact details'), t('Email addresses and phone numbers anywhere on the page')],
    'money' => [t('Money'), t('Amounts with a currency')],
    'words' => [t('My words'), t('The words you list below')],
    'titles' => [t('Task titles'), t('Titles of open tasks')],
    'descriptions' => [t('Descriptions and comments'), t('Whole Markdown blocks')],
];
$styles = [
    'blocks' => t('Blocks'),
    'ascii' => t('Dots'),
    'first' => t('First letter'),
    'blur' => t('Blur'),
    'pixelate' => t('Pixelate'),
];
$error = function (string $field) use ($errors) {
    return isset($errors[$field])
        ? '<p class="form-errors veil-error" id="veil-' . $field . '-error">' . $this->text->e($errors[$field]) . '</p>'
        : '';
};
$described = fn (string $field) => isset($errors[$field]) ? ' aria-describedby="veil-' . $field . '-error" aria-invalid="true"' : '';
$wordCount = count($settings['words']);
$hiddenCount = count($settings['hidden']);
?>
<div class="page-header">
    <h2><?= t('Privacy') ?></h2>
</div>

<p class="veil-intro"><?= t('Privacy mode masks names and other sensitive text on every page you see, so you can share your screen or stream. It changes only what you see: nothing is stored differently and the API is not masked.') ?></p>

<?php if ($this->veil->zonesUnavailable()): ?>
    <p class="alert alert-error veil-warning" role="alert"><?= t('Another plugin replaced the Markdown renderer, so whole descriptions and comments cannot be masked as blocks. Names and words inside them are still masked.') ?></p>
<?php endif ?>

<form method="post" action="<?= $this->url->href('VeilController', 'save', ['plugin' => 'Veil']) ?>" autocomplete="off" class="veil-settings">
    <?= $this->form->csrf() ?>

    <fieldset class="veil-group">
        <legend><?= t('Privacy mode') ?></legend>
        <input type="hidden" name="enabled" value="0">
        <label class="veil-check" for="veil-enabled">
            <input type="checkbox" id="veil-enabled" name="enabled" value="1" <?= $values['enabled'] ? 'checked' : '' ?>>
            <span><?= t('On: mask what I see') ?></span>
        </label>
        <p class="form-help"><?= t('You can also switch it from the user menu.') ?></p>
    </fieldset>

    <fieldset class="veil-group"<?= $described('categories') ?>>
        <legend><?= t('What to mask') ?></legend>
        <input type="hidden" name="categories[]" value="">
        <?php foreach ($categories as $key => [$label, $help]): ?>
            <label class="veil-check" for="veil-category-<?= $key ?>">
                <input type="checkbox" id="veil-category-<?= $key ?>" name="categories[]" value="<?= $key ?>" <?= in_array($key, $values['categories'], true) ? 'checked' : '' ?>>
                <span><?= $this->text->e($label) ?> <small><?= $this->text->e($help) ?></small></span>
            </label>
        <?php endforeach ?>
        <?= $error('categories') ?>
    </fieldset>

    <fieldset class="veil-group veil-styles"<?= $described('style') ?>>
        <legend><?= t('Mask style') ?></legend>
        <?php foreach (Masker::STYLES as $style): ?>
            <label class="veil-style" for="veil-style-<?= $style ?>">
                <input type="radio" id="veil-style-<?= $style ?>" name="style" value="<?= $style ?>" <?= $values['style'] === $style ? 'checked' : '' ?>>
                <span class="veil-style-name"><?= $this->text->e($styles[$style]) ?></span>
                <span class="veil-style-sample" aria-hidden="true"><?= $this->veil->sample($style) ?></span>
            </label>
        <?php endforeach ?>
        <?= $error('style') ?>
    </fieldset>

    <fieldset class="veil-group">
        <legend><?= t('My words') ?></legend>
        <?php if ($on): ?>
            <p class="veil-count"><?= $wordCount === 1 ? t('1 saved word') : t('%d saved words', $wordCount) ?>. <?= t('They stay hidden while privacy is on; turn it off to edit them.') ?></p>
            <label for="veil-words"><?= t('Add words, one per line') ?></label>
            <textarea id="veil-words" name="words" rows="3"<?= $described('words') ?>><?= $this->text->e($new_words ?? '') ?></textarea>
        <?php else: ?>
            <label for="veil-words"><?= t('Words to mask, one per line') ?></label>
            <textarea id="veil-words" name="words" rows="4"<?= $described('words') ?>><?= $this->text->e($new_words ?? implode("\n", $values['words'])) ?></textarea>
        <?php endif ?>
        <p class="form-help"><?= t('%d to %d characters each, at most %d words. Matching ignores case and stops at word edges.', VeilSettings::WORD_MIN, VeilSettings::WORD_MAX, VeilSettings::MAX_WORDS) ?></p>
        <?= $error('words') ?>
    </fieldset>

    <fieldset class="veil-group">
        <legend><?= t('Avatars') ?></legend>
        <input type="hidden" name="avatars" value="0">
        <label class="veil-check" for="veil-avatars">
            <input type="checkbox" id="veil-avatars" name="avatars" value="1" <?= $values['avatars'] ? 'checked' : '' ?>>
            <span><?= t('Blur avatars') ?></span>
        </label>
    </fieldset>

    <fieldset class="veil-group">
        <legend><?= t('Hidden projects') ?></legend>
        <?php if ($on): ?>
            <p class="veil-count"><?= $hiddenCount === 1 ? t('1 hidden project') : t('%d hidden projects', $hiddenCount) ?>. <?= t('Turn privacy off to change them.') ?></p>
        <?php elseif ($projects === []): ?>
            <p class="veil-count"><?= t('You are not a member of any project.') ?></p>
        <?php else: ?>
            <p class="form-help"><?= t('While privacy is on these projects disappear from lists, search and the dashboard, and opening one shows a neutral page.') ?></p>
            <input type="hidden" name="hidden[]" value="">
            <div class="veil-projects">
                <?php foreach ($projects as $id => $name): ?>
                    <label class="veil-check" for="veil-hidden-<?= (int) $id ?>">
                        <input type="checkbox" id="veil-hidden-<?= (int) $id ?>" name="hidden[]" value="<?= (int) $id ?>" <?= in_array((int) $id, $values['hidden'], true) ? 'checked' : '' ?>>
                        <span><?= $this->text->e($name) ?></span>
                    </label>
                <?php endforeach ?>
            </div>
        <?php endif ?>
        <?= $error('hidden') ?>
    </fieldset>

    <div class="form-actions">
        <button type="submit" class="btn btn-blue"><?= t('Save') ?></button>
    </div>
</form>
