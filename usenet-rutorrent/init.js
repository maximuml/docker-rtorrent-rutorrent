plugin.loadLang();

plugin.hash = null;

if (plugin.canChangeMenu()) {
	plugin.createMenu = theWebUI.createMenu;
	theWebUI.createMenu = function(e, id) {
		plugin.createMenu.call(this, e, id);
		if (plugin.enabled) {
			const hash = (this.getTable("trt").selCount == 1) ? (id || this.dID) : null;
			const canPost = hash && (hash.length == 40) && this.torrents[hash] && (this.torrents[hash].done == 1000);
			theContextMenu.add([theUILang.usenetUpload + '...', canPost ? () => plugin.showUsenet(hash) : null]);
		}
	}
}

plugin.showUsenet = function(hash) {
	plugin.hash = hash;
	theDialogManager.show('dlg_usenet');
}

theWebUI.usenetTest = function() {
	const button = $('#usenet_test');
	button.prop('disabled', true);
	$.ajax({
		url: 'plugins/usenet/action.php',
		method: 'POST',
		data: {cmd: 'test'},
		dataType: 'json',
		timeout: 20000,
	}).done(function(res) {
		const ok = res && Number(res.status) === 0;
		noty((res && res.message) || theUILang.usenetTestFailed, ok ? 'success' : 'error');
	}).fail(function() {
		noty(theUILang.usenetTestFailed, 'error');
	}).always(function() {
		button.prop('disabled', false);
	});
}

theWebUI.usenetPost = function() {
	const comment = $('#usenet_comment').val().trim();
	const groups = $('#usenet_groups').val().trim();
	if (!comment.length || !groups.length) {
		noty(theUILang.usenetBadData, "error");
		return;
	}
	theDialogManager.hide('dlg_usenet');
	theWebUI.startConsoleTask("usenet", plugin.name,
		{
			hash: plugin.hash,
			comment: comment,
			groups: groups,
			outdir: $('#usenet_outdir').val().trim(),
			par2: $('#usenet_par2').prop('checked') ? 1 : 0,
			archive: $('#usenet_archive').prop('checked') ? 1 : 0,
			volume: $('#usenet_volume').val().trim(),
			redundancy: $('#usenet_redundancy').val().trim(),
		},
		{
			noclose: true,
		},
	);
}

plugin.onTaskShowInterface = function() {
	$('#usenet_save').hide();
}

plugin.onTaskFinished = function(task, onBackground) {
	if (!onBackground && !task.status) {
		$('#usenet_taskno').val(task.no);
		$('#usenet_save').show();
	}
}

plugin.onLangLoaded = function() {
	const taskPlugin = thePlugins.get("_task");
	if (!taskPlugin.allStuffLoaded) {
		setTimeout(arguments.callee, 1000);
		return;
	}

	const content = $("<div>").addClass("cont").append(
		$("<fieldset>").append(
			$("<legend>").text(theUILang.usenetPostSettings),
			$("<div>").addClass("row").append(
				$("<div>").addClass("col-12 col-md-3").append(
					$("<label>").attr({for: "usenet_comment"}).text(theUILang.usenetComment),
				),
				$("<div>").addClass("col-12 col-md-9").append(
					$("<input>").attr({type: "text", id: "usenet_comment", maxlength: 300}).addClass("flex-grow-1"),
				),
			),
			$("<div>").addClass("row").append(
				$("<div>").addClass("col-12 col-md-3").append(
					$("<label>").attr({for: "usenet_groups"}).text(theUILang.usenetGroups),
				),
				$("<div>").addClass("col-12 col-md-9").append(
					$("<input>").attr({type: "text", id: "usenet_groups", maxlength: 200}).addClass("flex-grow-1"),
				),
			),
			$("<div>").addClass("row").append(
				$("<div>").addClass("col-12 col-md-3").append(
					$("<label>").attr({for: "usenet_outdir"}).text(theUILang.usenetOutdir),
				),
				$("<div>").addClass("col-12 col-md-9").append(
					$("<input>").attr({type: "text", id: "usenet_outdir", maxlength: 300}).addClass("flex-grow-1"),
				),
			),
		),
		$("<fieldset>").append(
			$("<legend>").text(theUILang.usenetArchive),
			$("<div>").addClass("row").append(
				$("<div>").addClass("col-12 col-md-6").append(
					$("<input>").attr({type: "checkbox", id: "usenet_archive"}),
					$("<label>").attr({for: "usenet_archive"}).text(theUILang.usenetArchiveEnabled),
				),
				$("<div>").addClass("col-12 col-md-3").append(
					$("<label>").attr({for: "usenet_volume"}).text(theUILang.usenetArchiveVolume),
				),
				$("<div>").addClass("col-12 col-md-3").append(
					$("<input>").attr({type: "text", id: "usenet_volume", maxlength: 10}),
				),
			),
		),
		$("<fieldset>").append(
			$("<legend>").text(theUILang.usenetPar2),
			$("<div>").addClass("row").append(
				$("<div>").addClass("col-12 col-md-6").append(
					$("<input>").attr({type: "checkbox", id: "usenet_par2"}),
					$("<label>").attr({for: "usenet_par2"}).text(theUILang.usenetPar2Enabled),
				),
				$("<div>").addClass("col-12 col-md-3").append(
					$("<label>").attr({for: "usenet_redundancy"}).text(theUILang.usenetPar2Redundancy),
				),
				$("<div>").addClass("col-12 col-md-3").append(
					$("<input>").attr({type: "text", id: "usenet_redundancy", maxlength: 10}),
				),
			),
		),
	);
	const buttons = $("<div>").addClass("buttons-list").append(
		$("<button>").attr({type: "button", id: "usenet_test"}).on("click", () => { theWebUI.usenetTest(); return false; }).text(theUILang.usenetTest),
		$("<button>").attr({type: "button"}).addClass("OK").on("click", () => { theWebUI.usenetPost(); return false; }).text(theUILang.usenetPost),
		$("<button>").attr({type: "button"}).addClass("Cancel").text(theUILang.Cancel),
	);
	theDialogManager.make('dlg_usenet', theUILang.usenetUpload, [content, buttons], true);

	theDialogManager.setHandler('dlg_usenet', 'beforeShow', () => {
		const torrent = plugin.hash ? theWebUI.torrents[plugin.hash] : null;
		$('#usenet_comment').val(torrent ? torrent.name : '');
		$('#usenet_groups').val(plugin.usenetSettings.groups || 'alt.binaries.test');
		$('#usenet_outdir').val(plugin.usenetSettings.outdir || '');
		$('#usenet_par2').prop('checked', plugin.usenetSettings.par2 != 0);
		$('#usenet_archive').prop('checked', plugin.usenetSettings.archive != 0);
		$('#usenet_volume').val(plugin.usenetSettings.volume || '100M').prop('disabled', plugin.usenetSettings.archive == 0);
		$('#usenet_redundancy').val(plugin.usenetSettings.redundancy || '10%').prop('disabled', plugin.usenetSettings.par2 == 0);
	});

	$('#usenet_par2').on('change', function() {
		$('#usenet_redundancy').prop('disabled', !$(this).prop('checked'));
	});
	$('#usenet_archive').on('change', function() {
		$('#usenet_volume').prop('disabled', !$(this).prop('checked'));
	});

	$('#tsk_btns').prepend(
		$("<button>").attr({type: "button", id: "usenet_save"}).text(theUILang.usenetSaveNzb).hide(),
	);
	$(document.body).append($("<iframe>").css({visibility: "hidden"}).attr({name: "usenet_nzb_frame", id: "usenet_nzb_frame"}).width(0).height(0));
	$(document.body).append(
		$('<form action="plugins/usenet/action.php" id="usenet_getnzb" method="post" target="usenet_nzb_frame">' +
			'<input type="hidden" name="cmd" value="getnzb">' +
			'<input type="hidden" name="no" id="usenet_taskno" value="0">' +
		'</form>').width(0).height(0),
	);
	$('#usenet_save').on('click', () => $('#usenet_getnzb').trigger('submit'));

	if (thePlugins.isInstalled("_getdir")) {
		new theWebUI.rDirBrowser("usenet_outdir");
	}
	plugin.markLoaded();
}

plugin.onRemove = function() {
	theDialogManager.hide('dlg_usenet');
}

plugin.langLoaded = function() {
	if (plugin.enabled) {
		plugin.onLangLoaded();
	}
}
