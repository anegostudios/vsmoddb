<?php
/**
 * @var array $file
 */

switch($file['mgStatus']):
	case MODGRADE_STATUS_PASSED : 
		?><a href="<?= MODGRADE_BASE_URL ?><?= $file['mgSlug'] /* security checked on ingres */ ?>" title="Modgrade found nothing harmful."><svg class="modgrade-shield"><use href="#sym-mg-passed" /></svg></a><?
		break;

	case MODGRADE_STATUS_WARNING: 
		?><a href="<?= MODGRADE_BASE_URL ?><?= $file['mgSlug'] /* security checked on ingres */ ?>" title="Modgrade has issued warnings:<?
			foreach(explode(',', $file['mgReasons']) as $r)
				echo '&#10;', modgradeFormatReason($r);
		?>"><svg class="modgrade-shield"><use href="#sym-mg-warning" /></svg></a><?
		break;

	case MODGRADE_STATUS_MALWARE: 
		?><a href="<?= MODGRADE_BASE_URL ?><?= $file['mgSlug'] /* security checked on ingres */ ?>" title="Modgrade identified this file as harmful:<?
			foreach(explode(',', $file['mgReasons']) as $r)
				echo '&#10;', modgradeFormatReason($r);
		?>"><svg class="modgrade-shield"><use href="#sym-mg-malware" /></svg></a><?
		break;

	default:
		?><span title="Modgrade status pending."><svg class="modgrade-shield"><use href="#sym-mg-pending" /></svg></span><?
		break;
endswitch;