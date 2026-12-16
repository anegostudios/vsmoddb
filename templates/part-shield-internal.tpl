<?php
/**
 * @var array $release
 */

if($release['mrStateFlags'] & (MOD_REQUEST_FLAG_SPAM | MOD_REQUEST_FLAG_WONTFIX)):
	?><a href="/t/<?= $release['requestId'] ?>" title="Internal review concluded as '<?= stringifyModerationRequestState(MOD_REQUEST_KIND_MANUAL_REVIEW, $release['mrStateFlags']) ?>'."><svg class="modgrade-shield"><use href="#sym-mg-error" /></svg></a><?
elseif($release['mrStateFlags'] & MOD_REQUEST_FLAG_USER_ACTION_REQUIRED):
	?><a href="/t/<?= $release['requestId'] ?>" title="Internal review requires author action."><svg class="modgrade-shield"><use href="#sym-shield-warning" /></svg></a><?
elseif($release['requestId']):
	?><a href="/t/<?= $release['requestId'] ?>" title="Internal review pending."><svg class="modgrade-shield"><use href="#sym-shield-pending" /></svg></a><?
else:
	?><span title="Internal review not pending / not deemed necessary."><svg class="modgrade-shield"><use href="#sym-shield-pending" /></svg></span><?
endif;