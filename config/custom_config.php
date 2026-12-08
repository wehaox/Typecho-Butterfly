<?php if (!defined('__TYPECHO_ROOT_DIR__')) exit; ?>
<?php
require_once __DIR__ . '/theme_updater.php';

function themeConfig($form)
{
    $currentVersion = butterflyGetInstalledThemeVersion();
    $currentUser = Typecho_Widget::widget('Widget_User');

    $db = Typecho_Db::get();
    $themeOptionName = 'theme:butterfly';
    $themeBackupOptionName = 'theme:butterflybf';
    $themeConfigRedirectUrl = rtrim(Helper::options()->siteUrl, '/') . '/admin/options-theme.php';
    $themeConfigNotice = '';
    $themeConfigNoticeRedirect = false;
    $themeConfigNoticeDelay = 0;

    $setThemeConfigNotice = function ($message, $redirect = false, $delay = 0) use (&$themeConfigNotice, &$themeConfigNoticeRedirect, &$themeConfigNoticeDelay) {
        $themeConfigNotice = $message;
        $themeConfigNoticeRedirect = $redirect;
        $themeConfigNoticeDelay = $delay;
    };

    $decodeThemeConfigValue = static function ($value) {
        if (is_array($value)) {
            return $value;
        }

        if (!is_string($value) || $value === '') {
            return array();
        }

        $unserializedValue = @unserialize($value, ['allowed_classes' => false]);
        if ($unserializedValue !== false || $value === 'b:0;') {
            return is_array($unserializedValue) ? $unserializedValue : array();
        }

        $jsonValue = json_decode($value, true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($jsonValue)) {
            return $jsonValue;
        }

        return array();
    };

    $currentThemeRow = $db->fetchRow($db->select()->from('table.options')->where('name = ?', $themeOptionName));
    $currentThemeValue = isset($currentThemeRow['value']) ? $currentThemeRow['value'] : '';
    $currentThemeSettings = $decodeThemeConfigValue($currentThemeValue);
    $themeExportFileName = 'butterfly-theme-backup-' . date('Ymd-His') . '.json';
    $themeExportJson = json_encode(array(
        'meta' => array(
            'theme' => 'butterfly',
            'version' => $currentVersion,
            'exported_at' => date('c'),
            'format' => 'butterfly-theme-backup',
            'format_version' => 1,
        ),
        'settings' => $currentThemeSettings,
    ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);

    if ($themeExportJson === false) {
        $themeExportJson = '';
    }

    $action = '';
    if (isset($_POST['type']) && trim((string) $_POST['type']) !== '') {
        $action = trim((string) $_POST['type']);
    } elseif (isset($_POST['import_action']) && trim((string) $_POST['import_action']) !== '') {
        $action = trim((string) $_POST['import_action']);
    }

    $themeUpdateState = butterflyGetThemeUpdateState($currentVersion, in_array($action, array('检查主题更新', '在线更新主题'), true));

    if ($action !== '') {
        $writeActions = array(
            '在线更新主题',
            '导入主题备份(JSON)',
            '备份主题数据',
            '还原主题数据',
            '删除备份数据',
            '清除所有缓存',
        );

        if (in_array($action, $writeActions, true) && (!$currentUser->hasLogin() || !$currentUser->pass('administrator'))) {
            $setThemeConfigNotice('只有管理员才可以执行该操作。');
        } else {
            if ($action === '检查主题更新') {
                $setThemeConfigNotice($themeUpdateState['status_message']);
            }

            if ($action === '在线更新主题') {
                $themeUpdateResult = butterflyRunThemeUpdate($currentVersion);
                $setThemeConfigNotice(
                    $themeUpdateResult['message'],
                    !empty($themeUpdateResult['redirect']),
                    !empty($themeUpdateResult['delay']) ? (int) $themeUpdateResult['delay'] : 0
                );
            }

            if ($action === '导入主题备份(JSON)') {
                $uploadErrorMessage = array(
                    UPLOAD_ERR_INI_SIZE => '上传的主题备份文件超过服务器限制，无法导入。',
                    UPLOAD_ERR_FORM_SIZE => '上传的主题备份文件超过表单限制，无法导入。',
                    UPLOAD_ERR_PARTIAL => '主题备份文件上传不完整，请重新导入。',
                    UPLOAD_ERR_NO_FILE => '未选择主题备份文件，无法导入。',
                    UPLOAD_ERR_NO_TMP_DIR => '服务器缺少临时目录，无法导入主题备份。',
                    UPLOAD_ERR_CANT_WRITE => '服务器无法写入上传文件，无法导入主题备份。',
                    UPLOAD_ERR_EXTENSION => '主题备份文件上传被中止，无法导入。',
                );
                $maxBackupSize = 1024 * 1024;

                if (!isset($_FILES['themeBackupJson']) || !isset($_FILES['themeBackupJson']['error'])) {
                    $setThemeConfigNotice('未选择主题备份文件，无法导入。');
                } elseif ((int) $_FILES['themeBackupJson']['error'] !== UPLOAD_ERR_OK) {
                    $uploadErrorCode = (int) $_FILES['themeBackupJson']['error'];
                    $setThemeConfigNotice(isset($uploadErrorMessage[$uploadErrorCode]) ? $uploadErrorMessage[$uploadErrorCode] : '主题备份文件上传失败，无法导入。');
                } elseif (!empty($_FILES['themeBackupJson']['size']) && (int) $_FILES['themeBackupJson']['size'] > $maxBackupSize) {
                    $setThemeConfigNotice('主题备份文件过大，无法导入。');
                } elseif (empty($_FILES['themeBackupJson']['tmp_name']) || !is_uploaded_file($_FILES['themeBackupJson']['tmp_name'])) {
                    $setThemeConfigNotice('未检测到有效的主题备份文件，无法导入。');
                } else {
                    $importJson = file_get_contents($_FILES['themeBackupJson']['tmp_name']);

                    if ($importJson === false || trim($importJson) === '') {
                        $setThemeConfigNotice('主题备份文件内容为空，无法导入。');
                    } else {
                        $importData = json_decode($importJson, true);

                        if (json_last_error() !== JSON_ERROR_NONE || !is_array($importData)) {
                            $setThemeConfigNotice('主题备份文件不是有效的 JSON，无法导入。');
                        } else {
                            if (
                                !isset($importData['meta'], $importData['settings'])
                                || !is_array($importData['meta'])
                                || !is_array($importData['settings'])
                                || ($importData['meta']['format'] ?? '') !== 'butterfly-theme-backup'
                                || ($importData['meta']['theme'] ?? '') !== 'butterfly'
                            ) {
                                $setThemeConfigNotice('主题备份文件格式不匹配，无法导入。');
                            } else {
                                $restoredThemeSettings = $importData['settings'];
                                $restoredThemeValue = serialize($restoredThemeSettings);

                                try {
                                    if ($currentThemeRow) {
                                        $update = $db->update('table.options')->rows(array('value' => $restoredThemeValue))->where('name = ?', $themeOptionName);
                                        $db->query($update);
                                    } else {
                                        $insert = $db->insert('table.options')->rows(array('name' => $themeOptionName, 'user' => '0', 'value' => $restoredThemeValue));
                                        $db->query($insert);
                                    }

                                    $setThemeConfigNotice('主题备份导入成功，配置已还原，请等待自动刷新！如果等不到请点击', true, 2000);
                                } catch (Exception $e) {
                                    $setThemeConfigNotice('主题备份导入失败：写入配置时出错。');
                                }
                            }
                        }
                    }
                }
            }

            if ($action === '备份主题数据') {
                if ($db->fetchRow($db->select()->from('table.options')->where('name = ?', $themeBackupOptionName))) {
                    $update = $db->update('table.options')->rows(array('value' => $currentThemeValue))->where('name = ?', $themeBackupOptionName);
                    $db->query($update);
                    $setThemeConfigNotice('备份已更新，请等待自动刷新！如果等不到请点击', true, 2500);
                } else {
                    if ($currentThemeValue) {
                        $insert = $db->insert('table.options')->rows(array('name' => $themeBackupOptionName, 'user' => '0', 'value' => $currentThemeValue));
                        $db->query($insert);
                        $setThemeConfigNotice('备份完成，请等待自动刷新！如果等不到请点击', true, 2500);
                    }
                }
            }

            if ($action === '还原主题数据') {
                if ($db->fetchRow($db->select()->from('table.options')->where('name = ?', $themeBackupOptionName))) {
                    $backupThemeRow = $db->fetchRow($db->select()->from('table.options')->where('name = ?', $themeBackupOptionName));
                    $backupThemeValue = $backupThemeRow['value'];
                    $update = $db->update('table.options')->rows(array('value' => $backupThemeValue))->where('name = ?', $themeOptionName);
                    $db->query($update);
                    $setThemeConfigNotice('检测到主题备份数据，恢复完成，请等待自动刷新！如果等不到请点击', true, 2000);
                } else {
                    $setThemeConfigNotice('没有主题备份数据，恢复不了哦！');
                }
            }

            if ($action === '删除备份数据') {
                if ($db->fetchRow($db->select()->from('table.options')->where('name = ?', $themeBackupOptionName))) {
                    $delete = $db->delete('table.options')->where('name = ?', $themeBackupOptionName);
                    $db->query($delete);
                    $setThemeConfigNotice('删除成功，请等待自动刷新，如果等不到请点击', true, 2500);
                } else {
                    $setThemeConfigNotice('不用删了！备份不存在！！！');
                }
            }

            if ($action === '清除所有缓存') {
                clearCache();
                $setThemeConfigNotice('缓存已清除，请等待自动刷新！如果等不到请点击', true, 2500);
            }
        }
    }

    ?>
    <link rel="stylesheet" href="<?php Helper::options()->themeUrl('css/themedash.css?v1.9.7'); ?>">
    <?php if ($themeConfigNotice !== '') : ?>
        <div class="tongzhi">
            <?php echo htmlspecialchars($themeConfigNotice, ENT_QUOTES, 'UTF-8'); ?>
            <?php if ($themeConfigNoticeRedirect) : ?>
                <a href="<?php echo htmlspecialchars($themeConfigRedirectUrl, ENT_QUOTES, 'UTF-8'); ?>">这里</a>
            <?php endif; ?>
        </div>
        <?php if ($themeConfigNoticeRedirect && $themeConfigNoticeDelay > 0) : ?>
            <script>window.setTimeout(function () { location = '<?php echo addslashes($themeConfigRedirectUrl); ?>'; }, <?php echo (int) $themeConfigNoticeDelay; ?>);</script>
        <?php endif; ?>
    <?php endif; ?>
    <div class="theme-config-shell" id="themeConfigShell">
        <aside class="theme-config-sidebar">
            <div class="theme-config-sidebar-inner">
                <div class="theme-config-panel theme-config-sidebar-header">
                    <div class="theme-config-sidebar-eyebrow">Butterfly Theme</div>
                    <h2>后台设置导航</h2>
                    <p>当前版本：<?php echo htmlspecialchars($currentVersion, ENT_QUOTES, 'UTF-8'); ?></p>
                    <?php /* 主题更新功能暂时隐藏
                    <p>最新版本：<?php echo htmlspecialchars($themeUpdateState['latest_version_display'], ENT_QUOTES, 'UTF-8'); ?></p>
                    <div class="theme-config-update-box" style="margin-top:12px;padding:12px;border-radius:12px;background:rgba(255,255,255,.72);border:1px solid rgba(0,0,0,.06);">
                        <div style="font-size:13px;line-height:1.8;color:#444;word-break:break-word;">
                            <?php echo htmlspecialchars($themeUpdateState['status_message'], ENT_QUOTES, 'UTF-8'); ?>
                            <?php if (!$themeUpdateState['permission_ok'] && $themeUpdateState['has_update']) : ?>
                                <br>请前往 Release 页面手动下载并覆盖主题目录。
                            <?php endif; ?>
                            <?php if ($themeUpdateState['download_name'] !== '') : ?>
                                <br>更新包：<?php echo htmlspecialchars($themeUpdateState['download_name'], ENT_QUOTES, 'UTF-8'); ?>
                            <?php endif; ?>
                        </div>
                        <form class="protected theme-config-update-actions" action="?butterflybf" method="post" style="margin-top:10px;display:flex;flex-wrap:wrap;gap:8px;">
                            <input type="submit" name="type" class="btn btn-s" value="检查主题更新" />
                            <input type="submit" name="type" class="btn btn-s" value="在线更新主题"<?php if (!$themeUpdateState['can_update']) : ?> disabled="disabled"<?php endif; ?> />
                            <a class="btn btn-s" href="<?php echo htmlspecialchars($themeUpdateState['release_url'], ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener noreferrer" style="display:inline-flex;align-items:center;justify-content:center;text-decoration:none;">前往Release下载</a>
                        </form>
                    </div>
                    */ ?>
                    <button type="button" class="theme-config-nav-toggle" id="themeConfigNavToggle" aria-expanded="false" aria-controls="themeConfigNavList">展开功能导航</button>
                </div>
                <div class='set_toc theme-config-panel'>
                    <div class="theme-config-nav-title">功能分组</div>
                    <div class='mtoc' id='themeConfigNavList'>
                        <a href='#cids'>文章置顶及公共部分</a>
                        <a href='#pjax'>PJAX设置</a>
                        <a href='#friends'>友情链接设置</a>
                        <a href='#reward'>打赏功能</a>
                        <a href='#aside'>侧边栏显示设置</a>
                        <a href='#beautifyBlock'>美化选项</a>
                        <a href='#contentEnhance'>内容与阅读增强</a>
                        <a href='#ShowLive2D'>Live2D和界面交互</a>
                        <a href='#otherCustom'>其他自定义内容</a>
                        <a href='#CustomColor'>自定义颜色</a>
                        <a href='#captchaVerify'>评论验证码</a>
                        <a href='#cache'>缓存设置</a>
                        <a href='#cids' id='point'>返回上次保存设置位置</a>
                    </div>
                </div>
                <form class="protected theme-config-panel theme-config-actions" action="?butterflybf" method="post" enctype="multipart/form-data" id="themeBackup">
                    <input type="submit" name="type" class="btn btn-s" value="备份主题数据" />
                    <input type="submit" name="type"  class="btn btn-s" value="还原主题数据" />
                    <input type="submit" name="type" class="btn btn-s" value="删除备份数据" />
                    <input type="submit" name="type" class="btn btn-s" value="清除所有缓存" />
                    <input type="button" class="btn btn-s" id="themeExportBackupTrigger" value="导出主题备份" data-filename="<?php echo htmlspecialchars($themeExportFileName, ENT_QUOTES, 'UTF-8'); ?>"<?php if ($themeExportJson === '') : ?> disabled="disabled"<?php endif; ?> />
                    <input type="file" name="themeBackupJson" id="themeBackupJson" accept=".json,application/json" style="display:none;" />
                    <input type="hidden" name="import_action" id="themeImportBackupType" value="" />
                    <input type="button" class="btn btn-s" id="themeImportBackupTrigger" value="导入主题备份" />
                    <div>选择导出的json文件后可导入还原数据</div>
                    <textarea id="themeBackupExportData" style="display:none;"><?php echo htmlspecialchars($themeExportJson, ENT_QUOTES, 'UTF-8'); ?></textarea>
                </form>
            </div>
        </aside>
        <div class="theme-config-content" id="themeConfigContent">
            <div class="theme-config-loading">页面加载后会自动整理设置项；如未整理成功，下方原始表单仍可直接使用。</div>
        </div>
    </div>
    <script>
        (function () {
            var exportTrigger = document.getElementById('themeExportBackupTrigger');
            var exportData = document.getElementById('themeBackupExportData');

            if (!exportTrigger || !exportData) {
                return;
            }

            exportTrigger.addEventListener('click', function () {
                var exportJson = exportData.value || '';
                var filename = exportTrigger.getAttribute('data-filename') || 'butterfly-theme-backup.json';

                if (!exportJson) {
                    window.alert('主题备份生成失败，请刷新页面后重试。');
                    return;
                }

                var blob = new Blob([exportJson], { type: 'application/json;charset=utf-8' });
                var downloadUrl = window.URL.createObjectURL(blob);
                var downloadLink = document.createElement('a');

                downloadLink.href = downloadUrl;
                downloadLink.download = filename;
                document.body.appendChild(downloadLink);
                downloadLink.click();
                document.body.removeChild(downloadLink);
                window.URL.revokeObjectURL(downloadUrl);
            });
        })();

        (function () {
            var importForm = document.getElementById('themeBackup');
            var importTrigger = document.getElementById('themeImportBackupTrigger');
            var importInput = document.getElementById('themeBackupJson');
            var importType = document.getElementById('themeImportBackupType');

            if (!importForm || !importTrigger || !importInput || !importType) {
                return;
            }

            importTrigger.addEventListener('click', function () {
                importInput.click();
            });

            importInput.addEventListener('change', function () {
                if (!importInput.files || !importInput.files[0]) {
                    return;
                }

                var selectedFile = importInput.files[0];
                var confirmMessage = '确认导入主题备份文件“' + selectedFile.name + '”并立即还原当前主题设置吗？此操作会覆盖现有主题配置。';

                if (window.confirm(confirmMessage)) {
                    importType.value = '导入主题备份(JSON)';
                    importForm.submit();
                } else {
                    importInput.value = '';
                    importType.value = '';
                }
            });
        })();
    </script>
    <script src="<?php Helper::options()->themeUrl('js/themecustom.js?v1.6.10'); ?>"></script>
    <?php
    $sticky_cids = new Typecho_Widget_Helper_Form_Element_Text('sticky_cids', NULL, NULL, '置顶文章的 cid', '<span style="color:#444;display:inline-block;font-family:arial;background:#E8EFD1;padding:8px;width:100%">按照排序输入, 请以半角逗号或空格分隔 cid</span>');
    $sticky_cids->setAttribute('id', 'cids');
    $form->addInput($sticky_cids);

    $slide_cids = new Typecho_Widget_Helper_Form_Element_Text('slide_cids', NULL, NULL, '主页轮播图文章的 cid', '填入自动开启，填入方式同上，<b style="color:red">注意：填入错误cid会导致页面出错</b>');
    $form->addInput($slide_cids);

    $enableApi = new Typecho_Widget_Helper_Form_Element_Select(
        'enableApi',
        array(
            'on' => '开',
            'off' => '关(默认)',
        ),
        'off',
        'API模式(实验性功能)',
        '介绍：API模式,开发中,此版无用'
    );
    $form->addInput($enableApi->multiMode());

    $StaticFile = new Typecho_Widget_Helper_Form_Element_Select(
        'StaticFile',
        array(
            'CDN' => 'CDN加载(默认)',
            'local' => '本地加载',
        ),
        'CDN',
        '博客静态资源加载方式',
        '介绍：无网络服务器或者CDN炸了可开启此项<br>
         将博客静态资源，如js、css、图片从服务器加载(会稍微增加服务器流量消耗)<br>
         注意：你需要额外<a href="https://github.com/wehaox/Typecho-Butterfly/releases/download/1.7.7/static-23.11.zip">下载</a>对应版本的静态资源放进主题根目录直接解压即可<br>
         此文件与下方的自定义CDN文件通用'
    );
    $form->addInput($StaticFile->multiMode());

    $CDNURL = new Typecho_Widget_Helper_Form_Element_Text(
        'CDNURL',
        NULL,
        NULL,
        '自定义CDNURL(由@origami-tech提供)',
        '需要选择博客静态资源加载方式为CDN加载 此项才会生效 且<b>本地加载>自定义CDNURL>jsdelivr源</b><br>
    注意：你需要额外<a href="https://github.com/wehaox/Typecho-Butterfly/releases/download/1.7.7/static-23.11.zip">下载</a>静态资源放CDN解压<br>
    链接填写规则：填写static文件夹的父文件夹 无需最后的/ 例如 https://pub-gcdn.starsdust.cn/libs/butterfly '
    );
    $form->addInput($CDNURL);

    $jsdelivrLink = new Typecho_Widget_Helper_Form_Element_Select(
        'jsdelivrLink',
        array(
            'cdn.jsdelivr.net' => '官方默认源',
            'cdn.jsdmirror.com' => 'jsdmirror源',
            'gcore.jsdelivr.net' => 'gcore源',
            'fastly.jsdelivr.net' => 'fastly源',
            'raw.fastgit.org' => 'fastgit源',
        ),
        'gcore.jsdelivr.net',
        'jsdelivr提供的cdn源切换(默认采用gcore源)',
        '需要开启上方的CDN加载'
    );
    $form->addInput($jsdelivrLink->multiMode());

    $NewTabLink = new Typecho_Widget_Helper_Form_Element_Select(
        'NewTabLink',
        array(
            'on' => '开启（默认）',
            'off' => '关闭',
        ),
        'on',
        '是否开启新标签打开外部链接',
        '介绍：非站内链接在新标签打开'
    );
    $form->addInput($NewTabLink->multiMode());

    $ExternalLinkConfirm = new Typecho_Widget_Helper_Form_Element_Select(
        'ExternalLinkConfirm',
        array(
            'off' => '关闭（默认）',
            'on' => '开启',
        ),
        'off',
        '是否开启站外链接点击二次确认',
        '介绍：点击站外链接时会弹出确认提示，防止误触跳转'
    );
    $form->addInput($ExternalLinkConfirm->multiMode());

    $showFramework = new Typecho_Widget_Helper_Form_Element_Select(
        'showFramework',
        array(
            'on' => '开启（默认）',
            'off' => '关闭',
        ),
        'on',
        '是否显示底部博客框架和主题',
        '介绍：你可以在这里关闭同时希望你可以<b>尊重本主题</b>'
    );
    $form->addInput($showFramework->multiMode());

    $Defend = new Typecho_Widget_Helper_Form_Element_Select(
        'Defend',
        array('off' => '关闭（默认）', 'on' => '开启'),
        'off',
        '是否开启网站维护或密码访问',
        '介绍： 下方密码留空则显示网站维护否则显示输入密码访问，登录用户不受限制'
    );
    $form->addInput($Defend->multiMode());

    $ThemePassword = new Typecho_Widget_Helper_Form_Element_Text('ThemePassword', NULL, NULL, _t('全站密码访问(非必填)'), _t('输入访问网站的密码，<b>需要在上方开启网站维护或密码访问</b>'));
    $form->addInput($ThemePassword);

    $NoQQ = new Typecho_Widget_Helper_Form_Element_Select(
        'NoQQ',
        array('off' => '关闭（默认）', 'on' => '开启'),
        'off',
        '是否开启网站禁止手机QQ访问',
        '介绍：烦人的QQ'
    );
    $form->addInput($NoQQ->multiMode());

    $SiteLogo = new Typecho_Widget_Helper_Form_Element_Text('SiteLogo', NULL, NULL, _t('站点名称设置为图片logo(非必填)'), _t('当设置此项时站点名称将不会在导航栏左上角显示,使用png格式'));
    $form->addInput($SiteLogo);

    $Sitefavicon = new Typecho_Widget_Helper_Form_Element_Text('Sitefavicon', NULL, NULL, _t('网站图标'), _t('网站图标，使用png格式，大小建议不超过64x64'));
    $form->addInput($Sitefavicon);

    $logoUrl = new Typecho_Widget_Helper_Form_Element_Text('logoUrl', NULL, _t('#null'), _t('作者头像'), _t('在这里填入图片地址，它会显示在右侧栏的作者头像'));
    $form->addInput($logoUrl);

    $authorGravatarEmail = new Typecho_Widget_Helper_Form_Element_Text(
            'authorGravatarEmail', 
            NULL, 
            NULL, 
            _t('作者Gravatar邮箱'), 
            _t('当头像模式选择为【使用Gravatar】时生效。填入你的Gravatar注册邮箱（如果是QQ邮箱会自动调用QQ头像）。')
        );
    $form->addInput($authorGravatarEmail);

    $LogoAvatarMode = new Typecho_Widget_Helper_Form_Element_Radio(
        'LogoAvatarMode',
        [
            'url' => '使用自定义头像URL',
            'gravatar' => '使用Gravatar'
        ],
        'url',
        _t('作者头像模式')
    );
    $form->addInput($LogoAvatarMode);

    $author_description = new Typecho_Widget_Helper_Form_Element_Text('author_description', NULL, _t('作者描述'), _t('作者描述'), _t('在这里填入站点描述，它会显示在右侧栏的作者信息'));
    $form->addInput($author_description);

    $author_site_description = new Typecho_Widget_Helper_Form_Element_Text('author_site_description', NULL, _t('个人网站'), _t('作者链接描述'), _t('作者链接描述'));
    $form->addInput($author_site_description);

    $author_site = new Typecho_Widget_Helper_Form_Element_Text('author_site', NULL, _t('#null'), _t('作者链接'), _t('在这里填入作者链接，它会显示在右侧栏的作者信息的个人网站上'));
    $form->addInput($author_site);

    $author_bottom = new Typecho_Widget_Helper_Form_Element_Textarea('author_bottom', NULL, _t(''), _t('侧栏作者信息最底部内容（非必填）'), _t('这里填入html代码,不会勿填'));
    $form->addInput($author_bottom);

    $announcement = new Typecho_Widget_Helper_Form_Element_Textarea('announcement', NULL, _t('这里是公告<br>'), _t('公告'), _t('在这里填入公告，它会显示在右侧栏的公告上,采用html写法'));
    $form->addInput($announcement);

    $AD = new Typecho_Widget_Helper_Form_Element_Textarea('AD', NULL, NULL, _t('广告(由@yzl3014提供)'), _t('在这里填入广告，填入后自动显示在侧栏中公告栏的下方，支持html'));
    $form->addInput($AD);

    $headerimg = new Typecho_Widget_Helper_Form_Element_Text('headerimg', NULL, _t('https://s2.loli.net/2023/01/18/bIJTVaR3MLPzcZ7.jpg'), _t('主页顶图(banner image)'), _t('填入主页头图链接'));
    $form->addInput($headerimg);

    $mobileHeaderImg = new Typecho_Widget_Helper_Form_Element_Text('mobileHeaderImg', NULL, _t(''), _t('移动端主页顶图(banner image for mobile)'), _t('在移动端显示的顶部图片，不填则使用默认顶图'));
    $form->addInput($mobileHeaderImg);

    $buildtime = new Typecho_Widget_Helper_Form_Element_Text('buildtime', NULL, _t('2021/04/05'), _t('建站时间'), _t('按照输入框内格式填写'));
    $form->addInput($buildtime);

    $outoftime = new Typecho_Widget_Helper_Form_Element_Text('outoftime', NULL, _t('15'), _t('文章过时提醒'), _t('设置文章过时提醒最大天数，默认15天，可在文章管理单独设置是否显示过期提醒'));
    $form->addInput($outoftime);

    $archivelink = new Typecho_Widget_Helper_Form_Element_Text('archivelink', NULL, _t('#null'), _t('侧栏文章(归档)链接'), _t('需在独立页面创建并手动填入链接'));
    $form->addInput($archivelink);

    $tagslink = new Typecho_Widget_Helper_Form_Element_Text('tagslink', NULL, _t('#null'), _t('侧栏标签链接'), _t('需在独立页面创建并手动填入链接'));
    $form->addInput($tagslink);

    $categorylink = new Typecho_Widget_Helper_Form_Element_Text('categorylink', NULL, _t('#null'), _t('侧栏分类链接'), _t('需在独立页面创建并手动填入链接'));
    $form->addInput($categorylink);

    $CloseComments = new Typecho_Widget_Helper_Form_Element_Select(
        'CloseComments',
        array(
            'off' => '关闭（默认）',
            "on" => '开启'
        ),
        'off',
        '全站关闭评论',
        '介绍：开启后所有文章不能评论'
    );
    $form->addInput($CloseComments->multiMode());

    $EnableCommentsLogin = new Typecho_Widget_Helper_Form_Element_Select(
        'EnableCommentsLogin',
        array(
            'off' => '关闭（默认）',
            "on" => '开启'
        ),
        'off',
        '开启用户评论区登录',
        '介绍：开启后在评论区会显示登录按钮
        '
    );
    $form->addInput($EnableCommentsLogin->multiMode());

    $ShowRelatedPosts = new Typecho_Widget_Helper_Form_Element_Select(
        'ShowRelatedPosts',
        array(
            'off' => '关闭（默认）',
            'on' => '开启',
        ),
        'off',
        '是否显示文章内相关推荐',
        '介绍：开启后文章结束后会显示相关的推荐文章(根据文章标签推荐，不一定每篇文章都会显示)'
    );
    $form->addInput($ShowRelatedPosts->multiMode());

    $RelatedPostsNum = new Typecho_Widget_Helper_Form_Element_Select(
        'RelatedPostsNum',
        array(
            '3' => '3篇（默认）',
            '6' => '6篇',
        ),
        '3',
        '相关推荐显示数量',
        '介绍：最多显示3篇或者6篇相关推荐文章'
    );
    $form->addInput($RelatedPostsNum->multiMode());

    $DefaultEncoding = new Typecho_Widget_Helper_Form_Element_Select(
        'DefaultEncoding',
        array(
            '2' => '简体（默认）',
            '1' => '繁体',
        ),
        '2',
        '博客默认字体',
        '介绍：如果你使用繁体写文章请选择繁体'
    );
    $form->addInput($DefaultEncoding->multiMode());

    $themeFontSize = new Typecho_Widget_Helper_Form_Element_Text('themeFontSize', NULL, _t(''), _t('默认字体大小'), _t('填入像素值，例如14px'));
    $form->addInput($themeFontSize);

    $GravatarSelect = new Typecho_Widget_Helper_Form_Element_Select(
        'GravatarSelect',
        array(
            "https://cravatar.cn/avatar/" => '中国官方源(默认)',
            "https://gravatar.loli.net/avatar/" => 'loli',
            'https://gravatar.helingqi.com/wavatar/' => '禾令奇',
            "https://sdn.geekzu.org/avatar/" => '极客族',
            "https://cdn.sep.cc/avatar/" => '九月的风',
            "https://gravatar.com/avatar/" => '官方源(被墙)',
        ),
        'https://cravatar.cn/avatar/',
        'gravatar源选择',
        '介绍：评论区头像gravatar源'
    );
    $GravatarSelect->setAttribute('id', 'gravatarlist');
    $form->addInput($GravatarSelect->multiMode());

    $baidustatistics = new Typecho_Widget_Helper_Form_Element_Text('baidustatistics', NULL, _t(''), _t('百度统计'), _t('仅需要https://hm.baidu.com/hm.js?xxxxxxxxxxxxxxxxxx部分即可'));
    $form->addInput($baidustatistics);

    $googleadsense = new Typecho_Widget_Helper_Form_Element_Text('googleadsense', NULL, _t(''), _t('谷歌广告(实验性功能)'), _t('填入client后的部分,如ca-pub-xxxxx'));
    $form->addInput($googleadsense);

    $EnablePjax = new Typecho_Widget_Helper_Form_Element_Select(
        'EnablePjax',
        array(
            'off' => '关闭（默认）',
            "on" => '开启'
        ),
        'off',
        '开启PJAX',
        '介绍：页面无刷新加载,有效提高页面加载速度<br>
         请先查看<a href="https://blog.haoi.net/archives/typecho-butterfly.html#cl-13">使用文档</a>'
    );
    $EnablePjax->setAttribute('id', 'pjax');
    $form->addInput($EnablePjax->multiMode());

    $PjaxCallBack = new Typecho_Widget_Helper_Form_Element_Textarea(
        'PjaxCallBack',
        NULL,
        NULL,
        'PJAX回调函数（非必填）',
        '用于解决开启pjax导致某些js失效问题(填入js代码)'
    );
    $form->addInput($PjaxCallBack);

    /* 友链设置 */
    $friendset = new Typecho_Widget_Helper_Form_Element_Select(
        'friendset',
        array(
            '0' => '主题模式',
            '1' => '插件模式',
        ),
        '0',
        '是否使用Link插件进行友链(需点击<a href="https://static.wehao.org/Links.zip">这里</a>下载)',
        '介绍：新手和手残党极其友好,默认从主题读取防止报错'
    );
    $friendset->setAttribute('id', 'friends');
    $form->addInput($friendset);

    $Friends = new Typecho_Widget_Helper_Form_Element_Textarea(
        'Friends',
        NULL,
        NULL,
        '友情链接（非必填）',
        '介绍：用于填写友情链接 <br />
         注意：需在独立页面创建友链，该项才会生效 <br />
         格式：博客名称 || 博客地址 || 博客头像 || 博客简介 <br />
         其他：一行一个，一行代表一个友链'
    );
    $form->addInput($Friends);

    $LazyLoad = new Typecho_Widget_Helper_Form_Element_Text(
        'LazyLoad',
        NULL,
        NULL,
        '全局懒加载图（非必填）',
        '介绍：用于修改懒加载图片 格式：base64 或者 图片url'
    );
    $form->addInput($LazyLoad);


    $ShowGlobalReward = new Typecho_Widget_Helper_Form_Element_Select(
        'ShowGlobalReward',
        array(
            'off' => '关闭（默认）',
            'show' => '开启打赏',
        ),
        'off',
        '是否开启全局文章打赏',
        '介绍：开启此功能所有文章将显示打赏'
    );
    $ShowGlobalReward->setAttribute('id', 'reward');
    $form->addInput($ShowGlobalReward->multiMode());

    /* 打赏设置 */
    $RewardInfo = new Typecho_Widget_Helper_Form_Element_Textarea(
        'RewardInfo',
        NULL,
        _t('微信 || https://cdn.jsdelivr.net/gh/wehaox/CDN@main/reward/wechat.jpg
    支付宝 || https://cdn.jsdelivr.net/gh/wehaox/CDN@main/reward/alipay.jpg'),
        '打赏信息（非必填）',
        '注意：需在开启打赏功能，该项才会显示 <br />
         格式：打赏名称 || 图片地址 <br />一行一个'
    );
    $form->addInput($RewardInfo);

    $sidebarBlock = new Typecho_Widget_Helper_Form_Element_Checkbox(
        'sidebarBlock',
        array(
            'ShowAuthorInfo' => _t('显示作者信息'),
            'ShowAnnounce' => _t('显示公告'),
            'ShowRecentPosts' => _t('显示最新文章'),
            'ShowRecentComments' => _t('显示最近回复'),
            'ShowCategory' => _t('显示分类'),
            'ShowTag' => _t('显示标签'),
            'ShowArchive' => _t('显示归档'),
            'ShowWebinfo' => _t('显示网站资讯'),
            'ShowOther' => _t('显示其它杂项'),
            'ShowMobileSide' => _t('手机端显示侧栏'),
            'ShowWeiboHot' => _t('显示微博热搜')
        ),
        array('ShowAuthorInfo', 'ShowAnnounce', 'ShowRecentPosts', 'ShowRecentComments', 'ShowCategory', 'ShowTag', 'ShowArchive', 'ShowWebinfo', 'ShowMobileSide'),
        _t('侧边栏显示')
    );
    $sidebarBlock->setAttribute('id', 'aside');
    $form->addInput($sidebarBlock->multiMode());
    // 在线人数显示
    $ShowOnlinePeople = new Typecho_Widget_Helper_Form_Element_Select(
        'ShowOnlinePeople',
        array(
            'on' => '开启',
            'off' => '关闭（默认）',
        ),
        'off',
        '是否显示在线人数',
        '介绍：侧栏网站咨询模块在线人数统计,防止某些虚拟主机无法开启导致500错误'
    );
    $form->addInput($ShowOnlinePeople->multiMode());

    $sidderArchiveNum = new Typecho_Widget_Helper_Form_Element_Text('sidderArchiveNum', NULL, _t('5'), _t('侧栏归档显示行数'), _t('默认为5'));
    $form->addInput($sidderArchiveNum);

    // 文章侧边栏设置
    $PostSidebarBlock = new Typecho_Widget_Helper_Form_Element_Checkbox(
        'PostSidebarBlock',
        array(
            'ShowAuthorInfo' => _t('显示作者信息'),
            'ShowAnnounce' => _t('显示公告'),
            'ShowRecentPosts' => _t('显示最新文章'),
            'ShowWebinfo' => _t('显示网站咨询'),
            'ShowOther' => _t('显示其它杂项'),
            'ShowWeiboHot' => _t('显示微博热搜')
        ),
        array('ShowAuthorInfo', 'ShowAnnounce', 'ShowRecentPosts', 'ShowWebinfo'),
        _t('文章侧边栏显示'),
        _t('说明:单独设置文章内侧栏')
    );
    $form->addInput($PostSidebarBlock->multiMode());

    // 美化选项
    $beautifyBlock = new Typecho_Widget_Helper_Form_Element_Checkbox(
        'beautifyBlock',
        array(
            'ShowBeautifyChange' => _t('是否开启美化(基于butterfly小康的魔改)'),
            'ShowColorTags' => _t('是否开启彩色标签云'),
            'ShowTopimg' => _t('是否显示主页顶图'),
            'PostShowTopimg' => _t('是否显示文章示顶图'),
            'PageShowTopimg' => _t('是否显示独立页面顶图'),
            'showLineNumber' => _t('是否显示代码块行号'),
            'showSnackbar' => _t('是否显示主题以及简繁切换弹窗'),
            'showLazyloadBlur' => _t('是否开启懒加载模糊效果'),
            'showButterflyClock' => _t('是否开启侧栏显示时钟(需要在下方填写和风和高德key)'),
            'showNoAlertSearch' => _t('是否开启无弹窗搜索框(开启后不会触发关键词请求)'),
        ),
        array('ShowTopimg', 'PostShowTopimg', 'PageShowTopimg', 'showLineNumber', 'showSnackbar', 'showLazyloadBlur'),
        _t('美化选项')
    );
    $beautifyBlock->setAttribute('id', 'beautifyBlock');
    $form->addInput($beautifyBlock->multiMode());

    // 封面位置
    $coverPosition = new Typecho_Widget_Helper_Form_Element_Select(
        'coverPosition',
        array(
            'left' => '靠左',
            'cross' => '交叉(默认)',
            'right' => '靠右',
        ),
        'cross',
        '主页文章列表封面显示位置',
        '个人还是还是觉得交叉好看'
    );
    $form->addInput($coverPosition->multiMode());

    $qweather_key = new Typecho_Widget_Helper_Form_Element_Text('qweather_key', NULL, null, _t('时钟和风天气key'), _t('<a href="https://github.com/anzhiyu-c/hexo-butterfly-clock-anzhiyu/#安装">按照教程获取key</a>'));
    $gaud_map_key = new Typecho_Widget_Helper_Form_Element_Text('gaud_map_key', NULL, null, _t('时钟高德地图web服务key'), _t('侧栏显示时钟用到的key，同上'));
    $form->addInput($qweather_key);
    $form->addInput($gaud_map_key);

    $EnableMermaid = new Typecho_Widget_Helper_Form_Element_Select(
        'EnableMermaid',
        array(
            'off' => '关闭（默认）',
            'on' => '开启',
        ),
        'off',
        '是否开启 Mermaid 图表渲染',
        '介绍：开启后可在文章中使用 ```mermaid 代码块渲染流程图、时序图、甘特图等（按需加载，支持亮暗模式切换与 PJAX）'
    );
    $EnableMermaid->setAttribute('id', 'contentEnhance');
    $form->addInput($EnableMermaid->multiMode());

    $MermaidLightTheme = new Typecho_Widget_Helper_Form_Element_Select(
        'MermaidLightTheme',
        array(
            'default' => 'default（默认）',
            'forest' => 'forest',
            'neutral' => 'neutral',
            'base' => 'base',
        ),
        'default',
        'Mermaid 亮色模式主题',
        '介绍：浅色模式下 Mermaid 图表的配色主题'
    );
    $form->addInput($MermaidLightTheme->multiMode());

    $MermaidDarkTheme = new Typecho_Widget_Helper_Form_Element_Select(
        'MermaidDarkTheme',
        array(
            'dark' => 'dark（默认）',
            'neutral' => 'neutral',
            'forest' => 'forest',
            'default' => 'default',
        ),
        'dark',
        'Mermaid 暗黑模式主题',
        '介绍：深色模式下 Mermaid 图表的配色主题'
    );
    $form->addInput($MermaidDarkTheme->multiMode());

    $MermaidOpenInNewTab = new Typecho_Widget_Helper_Form_Element_Select(
        'MermaidOpenInNewTab',
        array(
            'on' => '开启（默认）',
            'off' => '关闭',
        ),
        'on',
        'Mermaid 新标签页打开大图',
        '介绍：在图表右上角显示按钮，点击可在新标签页查看大图或保存 SVG'
    );
    $form->addInput($MermaidOpenInNewTab->multiMode());

    $MermaidZoomPan = new Typecho_Widget_Helper_Form_Element_Select(
        'MermaidZoomPan',
        array(
            'on' => '开启（默认）',
            'off' => '关闭',
        ),
        'on',
        'Mermaid 图表缩放与拖拽',
        '介绍：支持鼠标滚轮缩放、按住拖拽平移以及双击复位'
    );
    $form->addInput($MermaidZoomPan->multiMode());

    $EnableChartJs = new Typecho_Widget_Helper_Form_Element_Select(
        'EnableChartJs',
        array(
            'off' => '关闭（默认）',
            'on' => '开启',
        ),
        'off',
        '是否开启 Chart.js 数据图表渲染',
        '介绍：开启后可在文章中使用 ```chart 或 ```chartjs 代码块（JSON 格式）渲染交互式图表（按需加载，支持亮暗模式与 PJAX）'
    );
    $form->addInput($EnableChartJs->multiMode());

    $EnableAbcjs = new Typecho_Widget_Helper_Form_Element_Select(
        'EnableAbcjs',
        array(
            'off' => '关闭（默认）',
            'on' => '开启',
        ),
        'off',
        '是否开启 ABCJS 五线谱渲染',
        '介绍：开启后可在文章中使用 ```abc 代码块渲染五线谱乐谱（按需加载，支持 PJAX）'
    );
    $form->addInput($EnableAbcjs->multiMode());

    $PhotoFigcaption = new Typecho_Widget_Helper_Form_Element_Select(
        'PhotoFigcaption',
        array(
            'off' => '关闭（默认）',
            'on' => '开启',
        ),
        'off',
        '是否开启图片底部说明文字',
        '介绍：开启后自动将文章图片的 alt / title 描述显示在图片底部'
    );
    $form->addInput($PhotoFigcaption->multiMode());

    $TextAlignJustify = new Typecho_Widget_Helper_Form_Element_Select(
        'TextAlignJustify',
        array(
            'off' => '关闭（默认）',
            'on' => '开启',
        ),
        'off',
        '是否开启文章正文两端对齐',
        '介绍：开启后文章正文区域使用 text-align: justify 两端对齐排版'
    );
    $form->addInput($TextAlignJustify->multiMode());

    $CodeBlockHeightLimit = new Typecho_Widget_Helper_Form_Element_Text(
        'CodeBlockHeightLimit',
        NULL,
        '200',
        '代码块最大高度限制（px）',
        '介绍：超过该高度的代码块会自动折叠并显示展开按钮，填 0 表示不限制高度（默认 200）'
    );
    $form->addInput($CodeBlockHeightLimit);

    $AnchorAutoUpdate = new Typecho_Widget_Helper_Form_Element_Select(
        'AnchorAutoUpdate',
        array(
            'on' => '开启（默认）',
            'off' => '关闭',
        ),
        'on',
        '是否开启文章标题锚点自动更新',
        '介绍：滚动阅读文章时自动更新浏览器地址栏的标题锚点（#hash），关闭后保持地址栏不变'
    );
    $form->addInput($AnchorAutoUpdate->multiMode());

    $ShowLive2D = new Typecho_Widget_Helper_Form_Element_Select(
        'ShowLive2D',
        array(
            'off' => '关闭（默认）',
            "on" => '开启（GitHub默认）'
        ),
        'off',
        '开启Live2D人物模型（仅通过GitHub默认样式且不会在手机显示）',
        '介绍：开启后会在右下角显示一个小人，该功能采用远程调用不会消耗性能'
    );
    $ShowLive2D->setAttribute('id', 'ShowLive2D');
    $form->addInput($ShowLive2D->multiMode());

    // 弹窗提示
    $SnackbarPosition = new Typecho_Widget_Helper_Form_Element_Select(
        'SnackbarPosition',
        array(
            'top-left' => '左上(默认)',
            'top-center' => '中上',
            'top-right' => '右上',
            'bottom-left' => '左下',
            'bottom-center' => '中下',
            'bottom-right' => '右下',
        ),
        'top-left',
        '主题以及简繁切换弹窗位置',
        '选择其中一个,需要开启是否显示主题以及简繁切换弹窗 '
    );
    $form->addInput($SnackbarPosition->multiMode());

    $CursorEffects = new Typecho_Widget_Helper_Form_Element_Select(
        'CursorEffects',
        array(
            'off' => '关闭（默认）',
            'heart' => '鼠标点击效果:爱心',
            'fireworks' => '烟火效果',
        ),
        'off',
        '选择鼠标点击特效',
        '介绍：用于切换鼠标点击特效 '
    );
    $form->addInput($CursorEffects->multiMode());
    // 自定义subtitle
    $CustomSubtitle = new Typecho_Widget_Helper_Form_Element_Text(
        'CustomSubtitle',
        NULL,
        NULL,
        '自定义主页副标题/subtitle（非必填）',
        '介绍：不填则使用默认的一言api。'
    );
    $form->addInput($CustomSubtitle);

    $SubtitleLoop = new Typecho_Widget_Helper_Form_Element_Select(
        'SubtitleLoop',
        array(
            'true' => '开启循环打字（默认）',
            "false" => '关闭循环打字'
        ),
        'true',
        '副标题循环打字',
        '介绍：开启后主页副标题循环打字'
    );
    $form->addInput($SubtitleLoop->multiMode());


    $EnableAutoHeaderLink = new Typecho_Widget_Helper_Form_Element_Select(
        'EnableAutoHeaderLink',
        array(
            'on' => '开启（默认）',
            "off" => '关闭'
        ),
        'on',
        '自动生成导航栏独立页面链接',
        '介绍：如果你要自定义导航栏链接部分,你可以选择关闭此项'
    );
    $EnableAutoHeaderLink->setAttribute('id', 'otherCustom');
    $form->addInput($EnableAutoHeaderLink->multiMode());

    // 自定义导航栏链接
    $CustomHeaderLink = new Typecho_Widget_Helper_Form_Element_Textarea(
        'CustomHeaderLink',
        NULL,
        NULL,
        '自定义导航栏链接',
        '介绍：目前使用html写法 <b style="color:red">完全自定义链接记得关闭上方选项</b>'
    );
    $form->addInput($CustomHeaderLink);

    // 自定义认证用户
    $CustomAuthenticated = new Typecho_Widget_Helper_Form_Element_Textarea(
        'CustomAuthenticated',
        NULL,
        NULL,
        '自定义认证用户',
        '介绍：评论区认证用户专属头衔<br>
         格式：邮箱||认证头衔 如:<br> xxx@xxx.com||xxx认证<br>
        (一行一个)'
    );
    $form->addInput($CustomAuthenticated);

    // 自定义css和js
    $CustomCSS = new Typecho_Widget_Helper_Form_Element_Textarea(
        'CustomCSS',
        NULL,
        NULL,
        '自定义CSS样式（非必填）',
        '介绍：请填写自定义CSS内容，填写时无需填写style标签。'
    );
    $form->addInput($CustomCSS);

    $CustomScript = new Typecho_Widget_Helper_Form_Element_Textarea(
        'CustomScript',
        NULL,
        NULL,
        '自定义JS代码（非必填，请看下方介绍）',
        '介绍：请填写自定义JS内容，填写时无需填写script标签。<br />
         非专业人士请勿填写！'
    );
    $form->addInput($CustomScript);

    $CustomHead = new Typecho_Widget_Helper_Form_Element_Textarea(
        'CustomHead',
        NULL,
        NULL,
        '自定义head标签内位置内容',
        '介绍：填写如cdn的&lt;link&gt;标签、百度统计代码等等'
    );
    $form->addInput($CustomHead);

    $CustomBodyEnd = new Typecho_Widget_Helper_Form_Element_Textarea(
        'CustomBodyEnd',
        NULL,
        NULL,
        '自定义body标签末尾位置内容',
        '介绍：填写如cdn的&lt;script&gt;&lt;/script&gt;标签等等'
    );
    $form->addInput($CustomBodyEnd);

    $Customfooter = new Typecho_Widget_Helper_Form_Element_Textarea(
        'Customfooter',
        NULL,
        NULL,
        '自定义Footer内容',
        '介绍：网页底部的信息，如备案号等等(可使用html)'
    );
    $form->addInput($Customfooter);

    $themeColor = new Typecho_Widget_Helper_Form_Element_Text('themeColor', NULL, 
    _t('#eee'), _t('主题色'), _t('主要用于支持沉浸式状态栏的浏览器,默认为#eee'));
    $themeColor->setAttribute('id', 'CustomColor');
    $form->addInput($themeColor);
    //暗色模式选项
    $darkModeSelect = new Typecho_Widget_Helper_Form_Element_Select(
        'darkModeSelect',
        array(
            "1" => '始终亮色模式',
            '2' => '跟随系统（默认）',
            '3' => '跟随系统且按时间自动深色',
            '4' => '始终深色',
        ),
        '2',
        '暗色模式相关',
        '介绍：如果用户在左下角设置了颜色模式这里将不会生效'
    );
    $form->addInput($darkModeSelect->multiMode());

    $darkTime = new Typecho_Widget_Helper_Form_Element_Text('darkTime', NULL, 
    _t('7-20'), _t('自动暗色时间段'), _t('24小时格式,按照格式默认(20-7)填写,开始时间-结束时间(包含)'));
    $form->addInput($darkTime);

    //自定义颜色    
    $EnableCustomColor = new Typecho_Widget_Helper_Form_Element_Select(
        'EnableCustomColor',
        array(
            "false" => '关闭（默认）',
            'true' => '开启'
        ),
        'false',
        '开启主题自定义颜色(实验性功能)',
        '介绍：需要开启此选项下面的自定义颜色才能生效，且下面关于颜色的必填'
    );
    $form->addInput($EnableCustomColor->multiMode());

    $CustomColorMain = new Typecho_Widget_Helper_Form_Element_Text(
        'CustomColorMain',
        NULL,
        _t('#49b1f5'),
        '自定主题主要颜色',
        '介绍：使用hex格式或者颜色英文，如#fff、white'
    );
    $form->addInput($CustomColorMain);

    $CustomColorButtonBG = new Typecho_Widget_Helper_Form_Element_Text(
        'CustomColorButtonBG',
        NULL,
        _t('#49b1f5'),
        '自定按钮颜色',
        '介绍：同上'
    );
    $form->addInput($CustomColorButtonBG);

    $CustomColorButtonHover = new Typecho_Widget_Helper_Form_Element_Text(
        'CustomColorButtonHover',
        NULL,
        _t('#ff7242'),
        '自定按钮悬停色',
        '介绍：同上'
    );
    $form->addInput($CustomColorButtonHover);

    $CustomColorSelection = new Typecho_Widget_Helper_Form_Element_Text(
        'CustomColorSelection',
        NULL,
        _t('#00c4b6'),
        '自定文本选择色',
        '介绍：同上'
    );
    $form->addInput($CustomColorSelection);
    //自定义颜色end

    $siteKey = new Typecho_Widget_Helper_Form_Element_Text(
        'siteKey',
        NULL,
        null,
        '评论区谷歌验证码 <br> Site Key for reCAPTCHAv2:',
        '<a href="https://www.google.com/recaptcha/admin/create">点击获取密钥</a>'
    );
    $siteKey->setAttribute('id', 'captchaVerify');

    $secretKey = new Typecho_Widget_Helper_Form_Element_Text('secretKey', NULL, null, _t('Serect Key for reCAPTCHAv2:'), _t('填写两处密钥评论区自动开启谷歌验证码'));
    $form->addInput($siteKey);
    $form->addInput($secretKey);


    $hcaptchaSecretKey = new Typecho_Widget_Helper_Form_Element_Text(
        'hcaptchaSecretKey',
        NULL,
        null,
        '<hr> 评论区hcaptch人机验证 <br> 密钥(sietkey)- 使用它作为 secret 来检查用户令牌:',
        '<a href="https://dashboard.hcaptcha.com/welcome">点击获取密钥</a>'
    );

    $hcaptchaAPIKey = new Typecho_Widget_Helper_Form_Element_Text('hcaptchaAPIKey', NULL, null, _t('API 密钥:'), _t('填写两处密钥评论区自动开启hcaptch人机验证'));

    $form->addInput($hcaptchaSecretKey);
    $form->addInput($hcaptchaAPIKey);


    $turnstileSiteKey = new Typecho_Widget_Helper_Form_Element_Text(
        'turnstileSiteKey',
        NULL,
        null,
        '<hr>Cloudflare Turnstile人机验证 <br> 站点密钥(Site Key)- 使用它作为来检查用户令牌:',
        '<a href="https://dash.cloudflare.com/sign-up?to=/:account/turnstile">点击获取密钥</a>'
    );

    $turnstileKey = new Typecho_Widget_Helper_Form_Element_Text('turnstileKey', NULL, null, _t('密钥(Secret Key):'), _t('填写两处密钥评论区自动开启cloudflare Turnstile人机验证'));

    $form->addInput($turnstileSiteKey);
    $form->addInput($turnstileKey);

    $EnableCache = new Typecho_Widget_Helper_Form_Element_Select(
        'EnableCache',
        array(
            'off' => '关闭(默认)',
            'file' => '文件缓存',
            'redis' => 'redis缓存(暂不支持)',
        ),
        'off',
        '博客缓存(实验性功能)',
        '介绍：启用缓存可以减少数据库查询，确保usr/cache/目录下有足够的权限，服务器io过低不要开启文件缓存。未进行有效测试，请谨慎使用'
    );
    $EnableCache->setAttribute('id', 'cache');
    $form->addInput($EnableCache->multiMode());

    
    $CacheTime = new Typecho_Widget_Helper_Form_Element_Text(
        'CacheTime',
        NULL,
        '86400',
        '默认缓存时间（秒）',
        '介绍：设置默认的缓存过期时间，单位为秒。默认为86400秒（24小时）。'
    );
    $form->addInput($CacheTime);
    
    // 结束
}

function themeFields($layout)
{
    $thumb = new Typecho_Widget_Helper_Form_Element_Text(
        'thumb',
        NULL,
        NULL,
        '自定义文章缩略图',
        '填写时：将会显示填写的文章缩略图 <br>不填写时采用默认图片'
    );
    $layout->addItem($thumb);

    $summaryContent = new Typecho_Widget_Helper_Form_Element_Textarea(
        'summaryContent',
        NULL,
        NULL,
        '自定义文章摘要',
        '不喜欢自动生成的摘要？那就来自定义吧！'
    );
    $layout->addItem($summaryContent);

    $desc = new Typecho_Widget_Helper_Form_Element_Text(
        'desc',
        NULL,
        NULL,
        'SEO描述',
        '用于填写文章或独立页面的SEO描述，如果不填写则没有'
    );
    $layout->addItem($desc);

    $keywords = new Typecho_Widget_Helper_Form_Element_Text(
        'keywords',
        NULL,
        NULL,
        'SEO关键词',
        '用于填写文章或独立页面的SEO关键词，如果不填写则没有'
    );
    $layout->addItem($keywords);


    $showTimeWarning = new Typecho_Widget_Helper_Form_Element_Select(
        'showTimeWarning',
        array(
            'on' => '开启（默认）',
            'off' => '关闭'
        ),
        'on',
        '是否开启当前页面的文章过期警告',
        '用于单独设置当前文章的过期警告 <br /> <b>仅在文章内作用,独立页面无需改动</b> <br />'
    );
    $layout->addItem($showTimeWarning);

    $ShowReward = new Typecho_Widget_Helper_Form_Element_Select(
        'ShowReward',
        array(
            'off' => '关闭（默认）',
            'show' => '开启打赏',
        ),
        'off',
        '是否开启文章打赏',
        '介绍：开启此功能需要在主题设置中添加二维码图片'
    );
    $layout->addItem($ShowReward);
    $ShowToc = new Typecho_Widget_Helper_Form_Element_Select(
        'ShowToc',
        array(
            'show' => '开启（默认）',
            'off' => '关闭',
        ),
        'show',
        '是否显示文章目录',
        '介绍：或许有的文章不需要目录功能,默认是开启的,一般不需要设置'
    );
    $layout->addItem($ShowToc);

    $CopyRight = new Typecho_Widget_Helper_Form_Element_Select(
        'CopyRight',
        array(
            'on' => ' CC BY-NC-SA 4.0（默认）',
            'off' => '禁止转载',
        ),
        'on',
        '文章版权说明',
        '介绍：默认为CC BY-NC-SA 4.0'
    );
    $layout->addItem($CopyRight);

    $NoCover = new Typecho_Widget_Helper_Form_Element_Select(
        'NoCover',
        array(
            'on' => '显示封面',
            'off' => '不显示封面',
        ),
        'on',
        '主页是否显示封面',
        '介绍：这篇文章看来不需要封面'
    );
    $layout->addItem($NoCover);
}

function themeInit($archive)
{    

    // 初始化数据库中必要列
    $db = Typecho_Db::get();
    $viewsInitCache = getCache('views_column_checked', 86400);
    if ($viewsInitCache === false) {
        $viewsReady = false;
        try {
            $db->fetchRow($db->select('views')->from('table.contents')->limit(1));
            $viewsReady = true;
        } catch (Exception $e) {
            try {
                $db->query('ALTER TABLE ' . $db->getPrefix() . 'contents ADD COLUMN views INT DEFAULT 0;');
                $db->fetchRow($db->select('views')->from('table.contents')->limit(1));
                $viewsReady = true;
            } catch (Exception $ignored) {
            }
        }
        if ($viewsReady) {
            setCache('views_column_checked', 1);
        }
    }
    //初始化完成

    if (Helper::options()->EnablePjax == "on") {
        Helper::options()->commentsAntiSpam = false;
    }
    if ($archive->is('single')) {
        $archive->content = createCatalog($archive->content);
        $archive->content = ParseCode($archive->content);
    }
    $loginStatus = $archive->widget('Widget_User')->hasLogin();
    if (!empty(Helper::options()->siteKey) && !empty(Helper::options()->secretKey) && !$loginStatus) {
        comments_filter($archive);
    }
    if (!empty(Helper::options()->hcaptchaSecretKey) && !empty(Helper::options()->hcaptchaAPIKey) && !$loginStatus) {
        hcaptcha_filter($archive);
    }
    if (!empty(Helper::options()->turnstileSiteKey) && !empty(Helper::options()->turnstileKey) && !$loginStatus) {
        turnstile_filter($archive);
    }
    if ($archive->is('index')) {
        // echo '<script src="'..'"></script>';        
    }
    
    // api处理
    // if (Helper::options()->enableApi === "on") {
    //     $requestUri = $archive->request->getRequestUri();
    //     $API_PREFIX = '/api123/';
    //     if (strpos($requestUri, $API_PREFIX) === 0) {
    //         $apiPath = substr($requestUri, strlen($API_PREFIX));
    //         routeApiRequest($apiPath);
    //     }
    // }
}
?>
