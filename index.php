<?php
/* Copyright (C) 2026 E-dem SRL <support@e-dem.com>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    index.php
 * \ingroup empointage
 * \brief   Entry of the top menu: my time clock, or the team view.
 */

$res = 0;
if (!$res && file_exists("../main.inc.php")) {
	$res = @include "../main.inc.php";
}
if (!$res && file_exists("../../main.inc.php")) {
	$res = @include "../../main.inc.php";
}
if (!$res) {
	die("Include of main fails");
}

if (!isModEnabled('empointage') || !empty($user->socid)) {
	accessforbidden();
}
if ($user->hasRight('empointage', 'punch')) {
	header('Location: ' . dol_buildpath('/empointage/punch.php', 1));
} elseif ($user->hasRight('empointage', 'team') || $user->hasRight('empointage', 'all')) {
	header('Location: ' . dol_buildpath('/empointage/team.php', 1));
} else {
	accessforbidden();
}
exit;
