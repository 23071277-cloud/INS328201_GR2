<?php
/** @var array $data */
$priority = trim((string)($data['priority_label'] ?? ''));
$priorityClass = (string)($data['priority'] ?? '');
$giver = trim((string)($data['created_by_name'] ?? ''));
$due = trim((string)($data['due_at'] ?? ''));
if ($due === '' || $due === '-' || $due === 'Theo dieu phoi cua BQL') $due = '';
$fields = [
    ['V&#7883; tr&iacute;', (string)($data['location'] ?? '')],
    ['C&ocirc;ng t&#417;', (string)($data['meter'] ?? '')],
    ['Ti&#7879;n &iacute;ch', (string)($data['utility'] ?? '')],
    ['K&#7923; theo d&otilde;i', (string)($data['period'] ?? '')],
];
if ($giver !== '') $fields[] = ['Ng&#432;&#7901;i giao', $giver];
if ($due !== '') $fields[] = ['H&#7841;n x&#7917; l&yacute;', $due];
?>
<!doctype html>
<html lang='vi'><head><meta charset='UTF-8'><meta name='viewport' content='width=device-width,initial-scale=1'><meta name='x-apple-disable-message-reformatting'>
<title><?= e((string)$data['task_label']) ?></title>
<style>@media only screen and (max-width:640px){.mail-pad{padding-left:20px!important;padding-right:20px!important}.mail-title{font-size:29px!important}.info-col{display:block!important;width:100%!important}.info-gap{height:10px!important}.brand-sub{font-size:11px!important}}</style>
</head>
<body style='margin:0;padding:0;background:#eaf2f8;font-family:Arial,sans-serif;color:#102a43'>
<div style='display:none;max-height:0;overflow:hidden;opacity:0'><?= e((string)$data['task_label']) ?> - #<?= (int)$data['alert_id'] ?></div>
<table role='presentation' width='100%' cellpadding='0' cellspacing='0' border='0' style='background:#eaf2f8'>
<tr><td align='center' style='padding:24px 10px'>
<table role='presentation' width='100%' cellpadding='0' cellspacing='0' border='0' style='width:100%;max-width:640px;background:#fff;border:1px solid #dce8f1;border-radius:16px;border-collapse:separate;overflow:hidden'>
<tr><td style='background:#0b3659;padding:15px 24px;color:#fff'><table role='presentation' width='100%' cellpadding='0' cellspacing='0'><tr><td style='font-size:20px;font-weight:800;letter-spacing:.2px'>Energy DSS</td><td class='brand-sub' align='right' style='font-size:12px;color:#cce8f3'>ENERGY &amp; UTILITY DSS</td></tr></table></td></tr>
<tr><td><img src='<?= e((string)$data['header_src']) ?>' width='640' alt='Energy DSS' style='display:block;width:100%;max-width:640px;height:auto;border:0'></td></tr>
<tr><td class='mail-pad' style='padding:28px 34px 8px'>
<div style='font-size:12px;line-height:1.4;font-weight:800;letter-spacing:1.5px;color:#567086'>TH&Ocirc;NG B&Aacute;O NHI&#7878;M V&#7908;</div>
<div class='mail-title' style='margin-top:10px;font-size:34px;line-height:1.12;font-weight:800;letter-spacing:-.5px;color:#082d4c'>B&#7841;n c&oacute; nhi&#7879;m v&#7909;<br>ki&#7875;m tra m&#7899;i</div>
<table role='presentation' cellpadding='0' cellspacing='0' border='0' style='margin-top:18px'><tr>
<?php if ($priority !== ''): ?><td style='padding-right:10px'><span style='display:inline-block;padding:7px 14px;border-radius:7px;background:<?= $priorityClass === 'cao' ? '#f97316' : ($priorityClass === 'thap' ? '#20a77a' : '#e6a817') ?>;color:#fff;font-size:14px;font-weight:800'><?= e($priority) ?></span></td><?php endif; ?>
<td><span style='display:inline-block;padding:7px 14px;border-radius:7px;background:#0b426b;color:#fff;font-size:14px;font-weight:800'>#AL-<?= str_pad((string)(int)$data['alert_id'],4,'0',STR_PAD_LEFT) ?></span></td>
</tr></table>
</td></tr>
<tr><td class='mail-pad' style='padding:17px 34px 8px;font-size:16px;line-height:1.6;color:#31475b'>
<strong style='display:block;font-size:20px;color:#102a43'>Xin ch&agrave;o <?= e((string)$data['name']) ?>,</strong>
Ban Qu&#7843;n l&yacute; &#273;&atilde; giao b&#7841;n ki&#7875;m tra c&#7843;nh b&aacute;o sau:
</td></tr>
<tr><td class='mail-pad' style='padding:14px 34px 6px'>
<table role='presentation' width='100%' cellpadding='0' cellspacing='0' border='0'>
<?php foreach (array_chunk($fields,2) as $pair): ?><tr>
<?php foreach ($pair as $index=>$field): ?><?php if ($index===1): ?><td class='info-gap' width='10'></td><?php endif; ?>
<td class='info-col' width='49%' valign='top' style='background:#edf7fb;border-radius:11px;padding:15px 16px'>
<div style='font-size:12px;line-height:1.3;color:#708394'><?= $field[0] ?></div><div style='margin-top:4px;font-size:17px;line-height:1.35;font-weight:800;color:#0b2f4f'><?= e($field[1]) ?></div>
</td><?php endforeach; ?><?php if(count($pair)===1): ?><td class='info-gap' width='10'></td><td class='info-col' width='49%'></td><?php endif; ?>
</tr><tr><td colspan='3' height='10' style='height:10px'></td></tr><?php endforeach; ?>
</table></td></tr>
<tr><td class='mail-pad' style='padding:8px 34px 0'><table role='presentation' width='100%' cellpadding='0' cellspacing='0' border='0' style='border:1px solid #8ed5df;border-radius:11px;background:#f6fcfd;border-collapse:separate'><tr><td width='7' style='width:7px;background:#19b6ad;border-radius:10px 0 0 10px'></td><td style='padding:17px 18px'><div style='font-size:17px;font-weight:800;color:#0b2f4f'>N&#7897;i dung ki&#7875;m tra</div><div style='margin-top:7px;font-size:15px;line-height:1.65;color:#31475b'><?= nl2br(e((string)$data['content'])) ?></div></td></tr></table></td></tr>
<tr><td class='mail-pad' style='padding:22px 34px 26px'><a href='<?= e((string)$data['task_url']) ?>' style='display:block;padding:15px 20px;background:#0b426b;color:#fff;text-align:center;text-decoration:none;border-radius:9px;font-size:18px;font-weight:800'><?= html_entity_decode('Xem nhi&#7879;m v&#7909; &rarr;', ENT_QUOTES | ENT_HTML5, 'UTF-8') ?></a></td></tr>
<tr><td class='mail-pad' style='padding:0 34px 24px'><div style='border-top:1px solid #d9e3ea;padding-top:15px'><strong style='font-size:13px;color:#102a43'>ENERGY &amp; UTILITY DSS</strong><div style='margin-top:4px;font-size:12px;line-height:1.5;color:#718395'>Email th&ocirc;ng b&aacute;o t&#7921; &#273;&#7897;ng &middot; Vui l&ograve;ng kh&ocirc;ng tr&#7843; l&#7901;i.</div></div></td></tr>
</table></td></tr></table></body></html>
