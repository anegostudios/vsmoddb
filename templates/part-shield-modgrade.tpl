<?php
/**
 * @var array $file
 */

switch($file['mgStatus']):
	case MODGRADE_STATUS_PENDING_REQUEST:
		?><span title="Modgrade request pending."><svg class="modgrade-shield"><use href="#sym-shield-pending" /></svg></span><?
		break;

	case MODGRADE_STATUS_PENDING_RESPONSE:
		?><span title="Modgrade response pending."><svg class="modgrade-shield"><use href="#sym-shield-pending" /></svg></span><?
		break;

	case MODGRADE_STATUS_PASSED:
		?><a href="<?= MODGRADE_BASE_URL ?><?= $file['mgSlug'] /* security checked on ingres */ ?>" title="Modgrade found nothing harmful."><svg class="modgrade-shield"><use href="#sym-shield-good" /></svg></a><?
		break;

	case MODGRADE_STATUS_WARNING:
		?><a href="<?= MODGRADE_BASE_URL ?><?= $file['mgSlug'] /* security checked on ingres */ ?>" title="Modgrade has issued warnings:<?
			foreach(explode(',', $file['mgReasons']) as $r)
				echo '&#10;', modgradeFormatReason($r);
		?>"><svg class="modgrade-shield"><use href="#sym-shield-warning" /></svg></a><?
		break;

	case MODGRADE_STATUS_MALWARE:
		?><a href="<?= MODGRADE_BASE_URL ?><?= $file['mgSlug'] /* security checked on ingres */ ?>" title="Modgrade identified this file as harmful:<?
			foreach(explode(',', $file['mgReasons']) as $r)
				echo '&#10;', modgradeFormatReason($r);
		?>"><svg class="modgrade-shield"><use href="#sym-shield-error" /></svg></a><?
		break;

	case MODGRADE_STATUS_ERROR:
		?><span title="Modgrade error:<?
			foreach(explode(',', $file['mgReasons']) as $r)
				echo '&#10;', modgradeFormatReason($r);
		?>"><svg class="modgrade-shield"><use href="#sym-shield-warning" /></svg></span><?
		break;

	default:
		?><span title="Unknown status <?= $file['mgStatus'] ?>."><svg class="modgrade-shield"><use href="#sym-shield-pending" /></svg></span><?
		break;
endswitch;