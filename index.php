<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/ui.php';
require_once __DIR__ . '/includes/export.php';
$pdo=db();
$page=(string)($_GET['page']??(current_user()?'dashboard':'login'));
$me=current_user();

if ($_SERVER['REQUEST_METHOD']==='POST') {
    check_csrf();
    $action=(string)($_POST['action']??'');
    try {
        switch ($action) {
            case 'register':
                $name=trim((string)($_POST['name']??'')); $email=strtolower(trim((string)($_POST['email']??''))); $address=trim((string)($_POST['address']??'')); $pass=(string)($_POST['password']??'');
                if (mb_strlen($name)<2 || !filter_var($email,FILTER_VALIDATE_EMAIL) || mb_strlen($address)<3 || strlen($pass)<10 || $pass!==(string)($_POST['confirm_password']??'')) throw new RuntimeException('Enter valid details and a matching password with at least 10 characters.');
                $s=$pdo->prepare('INSERT INTO users(name,email,password,role,address) VALUES(?,?,?,\'member\',?)'); $s->execute([$name,$email,password_hash($pass,PASSWORD_DEFAULT),$address]);
                $newUid=(int)$pdo->lastInsertId();
                log_activity($newUid,'USER_REGISTERED','user',$newUid,'New resident registered: '.$name.' ('.$email.')',$name,'member');
                flash('success','Your member account is ready. Sign in to get started.'); go('login');
            case 'login':
                $loginEmail=strtolower(trim((string)($_POST['email']??'')));
                $s=$pdo->prepare('SELECT user_id,name,email,password,role,address,is_active FROM users WHERE email=?'); $s->execute([$loginEmail]); $u=$s->fetch();
                if (!$u || !password_verify((string)($_POST['password']??''),$u['password']) || !(int)$u['is_active']) {
                    log_activity($u?(int)$u['user_id']:null,'LOGIN_FAILED','user',$u?(int)$u['user_id']:null,'Failed sign-in attempt for '.$loginEmail,$u['name']??$loginEmail,$u['role']??'system');
                    throw new RuntimeException('The email or password is incorrect, or this account is disabled.');
                }
                session_regenerate_id(true); unset($u['password'],$u['is_active']); $_SESSION['user']=$u;
                log_activity((int)$u['user_id'],'USER_LOGIN','user',(int)$u['user_id'],'Signed in to Community Shelf',$u['name'],$u['role']);
                flash('success','Welcome back, '.$u['name'].'.'); go($u['role']==='admin'?'admin-dashboard':'dashboard');
            case 'logout':
                if ($me) log_activity((int)$me['user_id'],'USER_LOGOUT','user',(int)$me['user_id'],'Signed out',$me['name'],$me['role']);
                $_SESSION=[]; if (ini_get('session.use_cookies')) { $p=session_get_cookie_params(); setcookie(session_name(),'',time()-42000,$p['path'],$p['domain'],$p['secure'],$p['httponly']); } session_destroy(); header('Location: index.php'); exit;
            case 'save_profile':
                $u=require_login(); $name=trim((string)($_POST['name']??'')); $address=trim((string)($_POST['address']??''));
                if (mb_strlen($name)<2 || mb_strlen($address)<3) throw new RuntimeException('Name and pickup address are required.');
                $pdo->prepare('UPDATE users SET name=?,address=? WHERE user_id=?')->execute([$name,$address,$u['user_id']]); $_SESSION['user']['name']=$name; $_SESSION['user']['address']=$address;
                log_activity((int)$u['user_id'],'PROFILE_UPDATED','user',(int)$u['user_id'],'Updated profile and pickup address ('.$address.')');
                flash('success','Profile updated.'); go('profile');
            case 'save_item':
                $u=require_login(); $id=(int)($_POST['item_id']??0); $name=trim((string)($_POST['item_name']??'')); $desc=trim((string)($_POST['description']??'')); $loc=trim((string)($_POST['location']??'')); $cat=(int)($_POST['category_id']??0);
                if (!$name || !$desc || !$loc || !$cat) throw new RuntimeException('Complete all required item details.');
                $image = !empty($_FILES['image']) ? store_uploaded_item_image($_FILES['image']) : null;
                if ($id) { $s=$pdo->prepare('SELECT image_path,item_code FROM items WHERE item_id=? AND owner_id=?'); $s->execute([$id,$u['user_id']]); $old=$s->fetch(); if (!$old && $u['role']!=='admin') throw new RuntimeException('You can only edit your own listings.'); if ($u['role']==='admin' && !$old) { $s=$pdo->prepare('SELECT image_path,item_code FROM items WHERE item_id=?'); $s->execute([$id]); $old=$s->fetch(); } if (!$old) throw new RuntimeException('Listing not found.'); $pdo->prepare('UPDATE items SET item_name=?,category_id=?,description=?,location=?,image_path=COALESCE(?,image_path) WHERE item_id=?')->execute([$name,$cat,$desc,$loc,$image,$id]); $savedCode=$old['item_code']; $entityId=$id; }
                else { $pdo->beginTransaction(); $pdo->prepare('INSERT INTO items(owner_id,category_id,item_name,description,location,image_path) VALUES(?,?,?,?,?,?)')->execute([$u['user_id'],$cat,$name,$desc,$loc,$image]); $newId=(int)$pdo->lastInsertId(); $prefix=trim(substr((string)preg_replace('/[^A-Z0-9]+/','-',strtoupper($name)),0,32),'-'); if ($prefix==='') $prefix='ITEM'; $savedCode=$prefix.'-'.str_pad((string)$newId,3,'0',STR_PAD_LEFT); $pdo->prepare('UPDATE items SET item_code=? WHERE item_id=?')->execute([$savedCode,$newId]); $pdo->commit(); $entityId=$newId; }
                log_activity((int)$u['user_id'],$id?'ITEM_UPDATED':'ITEM_CREATED','item',$entityId,($id?'Updated':'Listed').' resource “'.$name.'” ('.$savedCode.')');
                flash('success','Item listing saved. Code: '.$savedCode); go('my-items');
            case 'delete_item':
                $u=require_login(); $id=(int)$_POST['item_id']; $sql='DELETE FROM items WHERE item_id=?'.($u['role']==='admin'?'':' AND owner_id=?'); $args=$u['role']==='admin'?[$id]:[$id,$u['user_id']]; $s=$pdo->prepare($sql); $s->execute($args);
                if ($s->rowCount()) log_activity((int)$u['user_id'],'ITEM_DELETED','item',$id,'Removed resource listing #'.$id);
                flash('success','Listing removed.'); go($u['role']==='admin'?'admin-items':'my-items');
            case 'availability':
                $u=require_login(); $id=(int)$_POST['item_id']; $value=(string)$_POST['availability']; if (!in_array($value,['available','unavailable'],true)) throw new RuntimeException('Invalid availability.'); $s=$pdo->prepare("UPDATE items i SET availability=? WHERE item_id=? AND (owner_id=? OR ?='admin') AND NOT EXISTS(SELECT 1 FROM borrowings b JOIN borrow_requests r ON r.request_id=b.request_id WHERE r.item_id=i.item_id AND b.status IN ('Active','Overdue'))"); $s->execute([$value,$id,$u['user_id'],$u['role']]); if (!$s->rowCount()) throw new RuntimeException('This item is borrowed or could not be updated.');
                log_activity((int)$u['user_id'],'ITEM_AVAILABILITY_CHANGED','item',$id,'Set item #'.$id.' availability to '.$value);
                flash('success','Availability updated.'); go($u['role']==='admin'?'admin-items':'my-items');
            case 'request_item':
                $u=require_login(); $id=(int)$_POST['item_id']; $s=$pdo->prepare("SELECT owner_id,availability,item_name FROM items WHERE item_id=?"); $s->execute([$id]); $item=$s->fetch(); if (!$item || (int)$item['owner_id']===(int)$u['user_id'] || $item['availability']!=='available') throw new RuntimeException('This item cannot be requested.');
                $s=$pdo->prepare("SELECT COUNT(*) FROM borrow_requests r LEFT JOIN borrowings b ON b.request_id=r.request_id WHERE r.item_id=? AND r.borrower_id=? AND (r.status='Pending' OR (r.status='Approved' AND (b.status IS NULL OR b.status<>'Returned')))"); $s->execute([$id,$u['user_id']]); if ($s->fetchColumn()) throw new RuntimeException('You already have an active request for this item.');
                $pdo->prepare("INSERT INTO borrow_requests(item_id,borrower_id) VALUES(?,?)")->execute([$id,$u['user_id']]); $reqId=(int)$pdo->lastInsertId();
                notify((int)$item['owner_id'],$u['name'].' requested to borrow your item.');
                log_activity((int)$u['user_id'],'BORROW_REQUEST_CREATED','borrow_request',$reqId,'Requested to borrow “'.$item['item_name'].'”');
                flash('success','Borrowing request sent to the owner.'); go('my-borrowings');
            case 'request_decision':
                $u=require_login(); if (!in_array($u['role'],['admin','member'],true)) throw new RuntimeException('Not allowed.'); $rid=(int)$_POST['request_id']; $choice=(string)$_POST['decision']; if (!in_array($choice,['Approved','Rejected'],true)) throw new RuntimeException('Invalid decision.'); $due=(string)($_POST['due_date']??'');
                if ($choice==='Approved' && (!preg_match('/^\d{4}-\d{2}-\d{2}$/',$due) || $due<date('Y-m-d'))) throw new RuntimeException('Choose a due date today or later.');
                $pdo->beginTransaction();
                if ($choice==='Approved') {
                    $sp=$pdo->prepare('CALL sp_approve_borrow_request(?, ?, ?)');
                    $sp->execute([$rid,(int)$u['user_id'],$due]);
                    $sp->closeCursor();
                } else {
                    $s=$pdo->prepare('SELECT r.*,i.owner_id,i.item_name FROM borrow_requests r JOIN items i ON i.item_id=r.item_id WHERE r.request_id=? FOR UPDATE'); $s->execute([$rid]); $r=$s->fetch();
                    if (!$r || ($u['role']!=='admin' && (int)$r['owner_id']!==(int)$u['user_id']) || $r['status']!=='Pending') throw new RuntimeException('This request is no longer pending or you cannot manage it.');
                    $pdo->prepare("UPDATE borrow_requests SET status='Rejected' WHERE request_id=?")->execute([$rid]);
                    notify((int)$r['borrower_id'],'Your request for “'.$r['item_name'].'” was rejected.');
                    log_activity((int)$u['user_id'],'BORROW_REQUEST_REJECTED','borrow_request',$rid,'Rejected request #'.$rid.' for “'.$r['item_name'].'”');
                }
                $pdo->commit(); flash('success','Request '.$choice.'.'); go($u['role']==='admin'?'admin-requests':'requests');
            case 'cancel_request':
                $u=require_login(); $rid=(int)$_POST['request_id']; $s=$pdo->prepare("UPDATE borrow_requests SET status='Cancelled' WHERE request_id=? AND borrower_id=? AND status='Pending'"); $s->execute([$rid,$u['user_id']]);
                if ($s->rowCount()) log_activity((int)$u['user_id'],'BORROW_REQUEST_CANCELLED','borrow_request',$rid,'Cancelled borrow request #'.$rid);
                flash($s->rowCount()?'success':'warning',$s->rowCount()?'Request cancelled.':'That request can no longer be cancelled.'); go('my-borrowings');
            case 'return_item':
                $u=require_login(); $rid=(int)$_POST['request_id']; $pdo->beginTransaction();
                $sp=$pdo->prepare('CALL sp_confirm_item_return(?, ?)');
                $sp->execute([$rid,(int)$u['user_id']]);
                $sp->closeCursor();
                $pdo->commit(); flash('success','Return confirmed and item made available.'); go($u['role']==='admin'?'admin-borrowings':'my-borrowings');
            case 'mark_read':
                $u=require_login(); if (isset($_POST['all'])) $pdo->prepare('UPDATE notifications SET is_read=1 WHERE user_id=?')->execute([$u['user_id']]); else $pdo->prepare('UPDATE notifications SET is_read=1 WHERE notification_id=? AND user_id=?')->execute([(int)$_POST['notification_id'],$u['user_id']]); flash('success','Notifications updated.'); go('notifications');
            case 'save_category':
                $u=require_admin(); $id=(int)($_POST['category_id']??0); $name=trim((string)$_POST['category_name']); if (mb_strlen($name)<2) throw new RuntimeException('Category name must have at least 2 characters.'); if ($id) $pdo->prepare('UPDATE categories SET category_name=? WHERE category_id=?')->execute([$name,$id]); else $pdo->prepare('INSERT INTO categories(category_name) VALUES(?)')->execute([$name]);
                log_activity((int)$u['user_id'],$id?'CATEGORY_UPDATED':'CATEGORY_CREATED','category',$id?:(int)$pdo->lastInsertId(),($id?'Updated':'Created').' category “'.$name.'”');
                flash('success','Category saved.'); go('admin-categories');
            case 'delete_category':
                $u=require_admin(); $cid=(int)$_POST['category_id']; $pdo->prepare('DELETE FROM categories WHERE category_id=?')->execute([$cid]);
                log_activity((int)$u['user_id'],'CATEGORY_DELETED','category',$cid,'Removed category #'.$cid);
                flash('success','Category removed.'); go('admin-categories');
            case 'toggle_user':
                $u=require_admin(); $id=(int)$_POST['user_id']; if ($id===(int)$u['user_id']) throw new RuntimeException('You cannot disable your own account.'); $pdo->prepare('UPDATE users SET is_active=1-is_active WHERE user_id=? AND role=\'member\'')->execute([$id]);
                log_activity((int)$u['user_id'],'MEMBER_STATUS_TOGGLED','user',$id,'Toggled account active status for member #'.$id);
                flash('success','Member account status updated.'); go('admin-users');
            default: throw new RuntimeException('Unknown action.');
        }
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $message=$ex instanceof PDOException && (string)$ex->getCode()==='23000'?'That value is already in use or linked records prevent this change.':$ex->getMessage();
        flash('danger',$message); go($page==='home'?'dashboard':$page);
    }
}

// Keep overdue status current whenever a page is opened.
$pdo->exec("UPDATE borrowings SET status='Overdue' WHERE status='Active' AND due_date<CURDATE()");
$events=rows("SELECT b.borrowing_id,b.request_id,b.status,b.due_date,r.borrower_id,i.item_name FROM borrowings b JOIN borrow_requests r ON r.request_id=b.request_id JOIN items i ON i.item_id=r.item_id WHERE b.status IN ('Active','Overdue') AND (b.due_date BETWEEN CURDATE() AND CURDATE()+INTERVAL 2 DAY OR b.due_date<CURDATE())");
foreach($events as $event){$type=$event['status']==='Overdue'?'overdue':'due_soon';$s=$pdo->prepare('INSERT IGNORE INTO notification_events(borrowing_id,event_type) VALUES(?,?)');$s->execute([$event['borrowing_id'],$type]);if($s->rowCount())notify((int)$event['borrower_id'],$type==='overdue'?'“'.$event['item_name'].'” is overdue. Please arrange its return.':'“'.$event['item_name'].'” is due soon ('.date_label($event['due_date']).').');}
if ($page==='logout') { $_POST=['action'=>'logout','csrf'=>csrf()]; }
$adminPages=['admin-dashboard','admin-users','admin-items','admin-categories','admin-requests','admin-borrowings','admin-overdue','admin-history','admin-reports','admin-logs','admin-export'];
if (in_array($page,$adminPages,true) || str_starts_with($page,'admin-')) require_admin();
if (in_array($page,['dashboard','my-items','add-item','edit-item','my-borrowings','notifications','profile','requests'],true)) require_login();
if (!$me && !in_array($page,['login','register'],true)) go('login');
if ($page==='dashboard' && (current_user()['role'] ?? '')==='admin') go('admin-dashboard');

$titles=['home'=>'Community Resource Sharing','catalog'=>'Browse resources','item'=>'Resource details','login'=>'Sign in','register'=>'Join the community','dashboard'=>'Your dashboard','my-items'=>'My listings','add-item'=>'Add a resource','edit-item'=>'Edit a resource','my-borrowings'=>'My borrowings','requests'=>'Requests for my items','notifications'=>'Notifications','profile'=>'My profile','admin-dashboard'=>'Admin dashboard','admin-users'=>'Manage members','admin-items'=>'Manage resources','admin-categories'=>'Manage categories','admin-requests'=>'Borrowing requests','admin-borrowings'=>'Active borrowings','admin-overdue'=>'Overdue items','admin-history'=>'Borrowing history','admin-reports'=>'Reports','admin-logs'=>'Activity audit log'];
$title=$titles[$page]??'Community Resource Sharing';
function rows(string $sql,array $params=[]): array { $s=db()->prepare($sql); $s->execute($params); return $s->fetchAll(); }
function one(string $sql,array $params=[]): ?array { $s=db()->prepare($sql); $s->execute($params); return $s->fetch()?:null; }

if ($page === 'admin-export') {
    $admin = require_admin();
    $format = strtolower((string)($_GET['format'] ?? 'pdf')) === 'xlsx' ? 'xlsx' : 'pdf';
    $scope = (string)($_GET['scope'] ?? 'all');
    if (!in_array($scope, ['all', 'borrowings', 'overdue', 'members', 'logs'], true)) {
        $scope = 'all';
    }

    log_activity((int)$admin['user_id'], 'REPORT_EXPORTED', 'report', null, 'Downloaded ' . strtoupper($format) . ' report (scope: ' . $scope . ')');

    $summaryKpis = [
        ['label' => 'Members', 'value' => (string)$pdo->query("SELECT COUNT(*) FROM v_member_information")->fetchColumn()],
        ['label' => 'Items', 'value' => (string)$pdo->query("SELECT COUNT(*) FROM items")->fetchColumn()],
        ['label' => 'Active Loans', 'value' => (string)$pdo->query("SELECT COUNT(*) FROM v_borrowing_records WHERE status IN ('Active','Overdue')")->fetchColumn()],
        ['label' => 'Overdue', 'value' => (string)$pdo->query("SELECT COUNT(*) FROM v_overdue_items")->fetchColumn()],
        ['label' => 'Returned', 'value' => (string)$pdo->query("SELECT COUNT(*) FROM v_borrowing_records WHERE status='Returned'")->fetchColumn()],
    ];

    $stamp = date('Ymd-His');
    $subtitle = 'Generated ' . date('M j, Y g:i A') . ' by ' . $admin['name'];

    if ($format === 'xlsx') {
        $sheets = [];
        if ($scope === 'all' || $scope === 'borrowings') {
            $bRows = rows('SELECT item_code,item_name,category_name,borrower_name,owner_name,borrow_date,due_date,return_date,status,overdue_days FROM v_borrowing_records ORDER BY borrow_date DESC, borrowing_id DESC');
            $sheets[] = [
                'name' => 'Borrowing Records',
                'headers' => ['Item Code', 'Resource', 'Category', 'Borrower', 'Owner', 'Borrowed', 'Due Date', 'Returned', 'Status', 'Overdue Days'],
                'rows' => array_map(static fn(array $r): array => [
                    (string)$r['item_code'], (string)$r['item_name'], (string)$r['category_name'],
                    (string)$r['borrower_name'], (string)$r['owner_name'], (string)$r['borrow_date'],
                    (string)$r['due_date'], (string)($r['return_date'] ?? '-'), (string)$r['status'], (int)$r['overdue_days']
                ], $bRows),
            ];
        }
        if ($scope === 'all' || $scope === 'overdue') {
            $oRows = rows('SELECT item_code,item_name,borrower_name,borrower_email,owner_name,borrow_date,due_date,overdue_days,status FROM v_overdue_items ORDER BY overdue_days DESC, due_date ASC');
            $sheets[] = [
                'name' => 'Overdue Items',
                'headers' => ['Item Code', 'Resource', 'Borrower', 'Borrower Email', 'Owner', 'Borrowed', 'Due Date', 'Overdue Days', 'Status'],
                'rows' => array_map(static fn(array $r): array => [
                    (string)$r['item_code'], (string)$r['item_name'], (string)$r['borrower_name'],
                    (string)$r['borrower_email'], (string)$r['owner_name'], (string)$r['borrow_date'],
                    (string)$r['due_date'], (int)$r['overdue_days'], (string)$r['status']
                ], $oRows),
            ];
        }
        if ($scope === 'all' || $scope === 'members') {
            $mRows = rows('SELECT name,email,address,is_active,listed_items,active_borrowings,pending_requests,overdue_count,created_at FROM v_member_information ORDER BY created_at DESC');
            $sheets[] = [
                'name' => 'Members',
                'headers' => ['Name', 'Email', 'Address', 'Status', 'Listed Items', 'Active Loans', 'Pending Requests', 'Overdue Count', 'Joined'],
                'rows' => array_map(static fn(array $r): array => [
                    (string)$r['name'], (string)$r['email'], (string)$r['address'],
                    (int)$r['is_active'] ? 'Active' : 'Disabled', (int)$r['listed_items'],
                    (int)$r['active_borrowings'], (int)$r['pending_requests'], (int)$r['overdue_count'], (string)$r['created_at']
                ], $mRows),
            ];
        }
        if ($scope === 'all') {
            $cRows = rows('SELECT c.category_name,COUNT(i.item_id) AS item_count,COUNT(r.request_id) AS borrow_count FROM categories c LEFT JOIN items i ON i.category_id=c.category_id LEFT JOIN borrow_requests r ON r.item_id=i.item_id GROUP BY c.category_id ORDER BY borrow_count DESC, c.category_name');
            $sheets[] = [
                'name' => 'Categories',
                'headers' => ['Category', 'Items Listed', 'Total Requests'],
                'rows' => array_map(static fn(array $r): array => [(string)$r['category_name'], (int)$r['item_count'], (int)$r['borrow_count']], $cRows),
            ];
        }
        if ($scope === 'all' || $scope === 'logs') {
            $lRows = rows('SELECT created_at,actor_name,actor_role,action,entity_type,entity_id,details,ip_address FROM activity_logs ORDER BY log_id DESC LIMIT 500');
            $sheets[] = [
                'name' => 'Activity Logs',
                'headers' => ['Timestamp', 'Actor', 'Role', 'Action', 'Entity', 'Entity ID', 'Details', 'IP'],
                'rows' => array_map(static fn(array $r): array => [
                    (string)$r['created_at'], (string)($r['actor_name'] ?? 'System'), (string)$r['actor_role'],
                    (string)$r['action'], (string)$r['entity_type'], (string)($r['entity_id'] ?? '-'),
                    (string)$r['details'], (string)($r['ip_address'] ?? '-')
                ], $lRows),
            ];
        }
        export_xlsx_report("community-shelf-{$scope}-{$stamp}.xlsx", $sheets);
    }

    if ($scope === 'members') {
        $data = rows('SELECT name,email,address,is_active,listed_items,active_borrowings,overdue_count FROM v_member_information ORDER BY created_at DESC');
        export_pdf_report(
            'Community Shelf - Member Directory Report',
            $subtitle,
            $summaryKpis,
            [
                ['label' => 'Member Name', 'width' => 18],
                ['label' => 'Email', 'width' => 24],
                ['label' => 'Address', 'width' => 24],
                ['label' => 'Status', 'width' => 10],
                ['label' => 'Items', 'width' => 8],
                ['label' => 'Loans', 'width' => 8],
                ['label' => 'Overdue', 'width' => 8],
            ],
            array_map(static fn(array $r): array => [
                (string)$r['name'], (string)$r['email'], (string)$r['address'],
                (int)$r['is_active'] ? 'Active' : 'Disabled',
                (string)$r['listed_items'], (string)$r['active_borrowings'], (string)$r['overdue_count']
            ], $data),
            "community-shelf-members-{$stamp}.pdf"
        );
    } elseif ($scope === 'overdue') {
        $data = rows('SELECT item_code,item_name,borrower_name,owner_name,borrow_date,due_date,overdue_days,status FROM v_overdue_items ORDER BY overdue_days DESC, due_date ASC');
        export_pdf_report(
            'Community Shelf - Overdue Items Report',
            $subtitle,
            $summaryKpis,
            [
                ['label' => 'Item Code', 'width' => 14],
                ['label' => 'Resource', 'width' => 22],
                ['label' => 'Borrower', 'width' => 17],
                ['label' => 'Owner', 'width' => 17],
                ['label' => 'Borrowed', 'width' => 11],
                ['label' => 'Due Date', 'width' => 11],
                ['label' => 'Days Late', 'width' => 8],
            ],
            array_map(static fn(array $r): array => [
                (string)$r['item_code'], (string)$r['item_name'], (string)$r['borrower_name'],
                (string)$r['owner_name'], (string)$r['borrow_date'], (string)$r['due_date'],
                (string)$r['overdue_days'] . 'd'
            ], $data),
            "community-shelf-overdue-{$stamp}.pdf"
        );
    } elseif ($scope === 'logs') {
        $data = rows('SELECT created_at,actor_name,actor_role,action,entity_type,details,ip_address FROM activity_logs ORDER BY log_id DESC LIMIT 250');
        export_pdf_report(
            'Community Shelf - Activity Audit Log',
            $subtitle,
            $summaryKpis,
            [
                ['label' => 'Timestamp', 'width' => 17],
                ['label' => 'Actor', 'width' => 14],
                ['label' => 'Role', 'width' => 8],
                ['label' => 'Action', 'width' => 21],
                ['label' => 'Details', 'width' => 30],
                ['label' => 'IP', 'width' => 10],
            ],
            array_map(static fn(array $r): array => [
                (string)$r['created_at'], (string)($r['actor_name'] ?? 'System'),
                (string)$r['actor_role'], (string)$r['action'],
                (string)$r['details'], (string)($r['ip_address'] ?? '-')
            ], $data),
            "community-shelf-logs-{$stamp}.pdf"
        );
    } else {
        $data = rows('SELECT item_code,item_name,borrower_name,owner_name,borrow_date,due_date,status,overdue_days FROM v_borrowing_records ORDER BY borrow_date DESC, borrowing_id DESC LIMIT 250');
        export_pdf_report(
            'Community Shelf - Borrowing & Activity Report',
            $subtitle,
            $summaryKpis,
            [
                ['label' => 'Item Code', 'width' => 14],
                ['label' => 'Resource', 'width' => 22],
                ['label' => 'Borrower', 'width' => 16],
                ['label' => 'Owner', 'width' => 16],
                ['label' => 'Borrowed', 'width' => 10],
                ['label' => 'Due Date', 'width' => 10],
                ['label' => 'Status', 'width' => 12],
            ],
            array_map(static fn(array $r): array => [
                (string)$r['item_code'], (string)$r['item_name'], (string)$r['borrower_name'],
                (string)$r['owner_name'], (string)$r['borrow_date'], (string)$r['due_date'],
                (string)$r['status'] . ((int)$r['overdue_days'] > 0 && $r['status'] !== 'Returned' ? ' (' . $r['overdue_days'] . 'd)' : '')
            ], $data),
            "community-shelf-{$scope}-{$stamp}.pdf"
        );
    }
}
function form_start(array $hidden=[]): void { echo '<input type="hidden" name="csrf" value="'.e(csrf()).'">'; foreach($hidden as $k=>$v) echo '<input type="hidden" name="'.e($k).'" value="'.e($v).'">'; }
function item_card(array $i): void { echo '<div class="col"><article class="card item-card h-100">'; if ($i['image_path']) echo '<img class="card-img-top item-image" src="'.e($i['image_path']).'" alt="'.e($i['item_name']).'">'; else echo '<div class="item-image placeholder-art"><span>+</span></div>'; echo '<div class="card-body d-flex flex-column"><div class="d-flex justify-content-between align-items-center gap-2 mb-2"><span class="eyebrow">'.e($i['category_name']).'</span>'.status_badge($i['availability']).'</div><div class="item-code">Code · '.e($i['item_code']??'Pending code').'</div><h3 class="h5 mb-2">'.e($i['item_name']).'</h3><p class="text-secondary small mb-3">'.e(mb_strimwidth($i['description'],0,115,'…')).'</p><div class="mt-auto small text-secondary d-flex flex-column gap-1"><span class="d-inline-flex align-items-center gap-1">'.ui_icon('map-pin','ui-icon').' '.e($i['location']).'</span><span>Shared by '.e($i['owner_name']).'</span></div><a class="btn btn-outline-dark mt-3" href="index.php?page=item&id='.(int)$i['item_id'].'">See details</a></div></article></div>'; }
$isAuthPage = in_array($page, ['login', 'register'], true);
$navItems = sidebar_nav_items($me);
$firstName = $me ? explode(' ', trim($me['name']))[0] : '';
$initials = $me ? strtoupper(implode('', array_map(static fn(string $w): string => mb_substr($w, 0, 1), array_slice(preg_split('/\s+/', trim($me['name'])) ?: ['U'], 0, 2)))) : '';
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title><?=e($title)?> · Community Shelf</title><link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin><link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap" rel="stylesheet"><link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"><link href="assets/css/style.css?v=community-shelf-ui-15" rel="stylesheet"></head><body>
<?php if ($isAuthPage): ?>
<main class="auth-showcase">
  <div class="auth-showcase-inner">
    <div class="auth-hero-col">
      <div class="auth-title-block">
        <h1 class="auth-hero-title">Kaduolan<br>Subdivision</h1>
        <p class="auth-hero-sub">A Secure, Connected, and Well-Managed Community.</p>
      </div>
      <div class="auth-badges-row">
        <div class="auth-feature-badge">
          <div class="auth-feature-circle"><?=ui_icon('shield')?></div>
          <span>Secure<br>Community</span>
        </div>
        <div class="auth-feature-badge">
          <div class="auth-feature-circle"><?=ui_icon('users')?></div>
          <span>Resident<br>Services</span>
        </div>
        <div class="auth-feature-badge">
          <div class="auth-feature-circle"><?=ui_icon('leaf')?></div>
          <span>Community<br>Engagement</span>
        </div>
      </div>
    </div>
    <div class="auth-panel-card <?=$page==='register'?'wide':''?>">
      <div class="auth-brand-header">
        <a href="index.php" class="text-decoration-none d-inline-block">
          <img class="auth-logo-img" src="assets/images/kaduolan_logo.jpg" alt="Kaduolan Subdivision">
        </a>
      </div>
      <?php if (!empty($_SESSION['flash'])): $f=$_SESSION['flash']; unset($_SESSION['flash']); ?><div class="alert alert-<?=e($f['type'])?> alert-dismissible fade show" role="alert"><?=e($f['message'])?><button class="btn-close" data-bs-dismiss="alert"></button></div><?php endif; ?>
      <?php if ($page==='login'): ?>
        <h2 class="auth-card-title">Welcome Back!</h2>
        <p class="auth-card-desc">Log in to your Kaduolan Subdivision account.</p>
        <form method="post" class="vstack gap-3">
          <?php form_start(['action'=>'login']); ?>
          <div class="input-icon-group">
            <span class="input-icon-left"><?=ui_icon('user')?></span>
            <input class="form-control" type="email" name="email" placeholder="Email or Username" required autocomplete="email" aria-label="Email address">
          </div>
          <div class="input-icon-group">
            <span class="input-icon-left"><?=ui_icon('lock')?></span>
            <input class="form-control" id="loginPassword" type="password" name="password" placeholder="Password" required autocomplete="current-password" aria-label="Password">
            <button class="input-eye-btn" type="button" data-toggle-password="loginPassword" aria-label="Show or hide password" aria-pressed="false">
              <span data-eye-open><?=ui_icon('eye')?></span>
              <span class="d-none" data-eye-closed><?=ui_icon('eye-off')?></span>
            </button>
          </div>
          <div class="auth-meta-row">
            <label class="auth-check-label"><input type="checkbox" name="remember_ui" value="1"> Remember me</label>
            <button class="auth-helper-link" type="button" id="forgotHelpBtn">Forgot password?</button>
          </div>
          <div class="auth-helper-note d-none" id="forgotHelpNote">Contact your community administrator if you need help resetting your password.</div>
          <button class="btn btn-dark btn-lg w-100 d-inline-flex align-items-center justify-content-center gap-2">Log In <?=ui_icon('arrow-right')?></button>
        </form>
        <div class="auth-divider"><span>or</span></div>
        <a class="auth-secondary-btn" href="index.php?page=register"><?=ui_icon('user-plus')?> Create an Account</a>
      <?php else: ?>
        <h2 class="auth-card-title">Create Account</h2>
        <p class="auth-card-desc">Join Kaduolan Subdivision to share and borrow nearby.</p>
        <form method="post" class="vstack gap-3">
          <?php form_start(['action'=>'register']); ?>
          <div class="input-icon-group">
            <span class="input-icon-left"><?=ui_icon('user')?></span>
            <input class="form-control" name="name" maxlength="120" placeholder="Full name" required aria-label="Full name">
          </div>
          <div class="input-icon-group">
            <span class="input-icon-left"><?=ui_icon('inbox')?></span>
            <input class="form-control" type="email" name="email" placeholder="Email address" required aria-label="Email address">
          </div>
          <div class="input-icon-group">
            <span class="input-icon-left"><?=ui_icon('map-pin')?></span>
            <input class="form-control" name="address" placeholder="Address or pickup location" required aria-label="Address or pickup location">
          </div>
          <div class="row g-2">
            <div class="col-sm-6">
              <div class="input-icon-group">
                <span class="input-icon-left"><?=ui_icon('lock')?></span>
                <input class="form-control" id="regPassword" type="password" name="password" minlength="10" placeholder="Password (10+)" required aria-label="Password">
                <button class="input-eye-btn" type="button" data-toggle-password="regPassword" aria-label="Show or hide password" aria-pressed="false">
                  <span data-eye-open><?=ui_icon('eye')?></span>
                  <span class="d-none" data-eye-closed><?=ui_icon('eye-off')?></span>
                </button>
              </div>
            </div>
            <div class="col-sm-6">
              <div class="input-icon-group">
                <span class="input-icon-left"><?=ui_icon('lock')?></span>
                <input class="form-control" id="regConfirmPassword" type="password" name="confirm_password" minlength="10" placeholder="Confirm password" required aria-label="Confirm password">
                <button class="input-eye-btn" type="button" data-toggle-password="regConfirmPassword" aria-label="Show or hide confirm password" aria-pressed="false">
                  <span data-eye-open><?=ui_icon('eye')?></span>
                  <span class="d-none" data-eye-closed><?=ui_icon('eye-off')?></span>
                </button>
              </div>
            </div>
          </div>
          <button class="btn btn-dark btn-lg w-100 d-inline-flex align-items-center justify-content-center gap-2">Create Member Account <?=ui_icon('arrow-right')?></button>
        </form>
        <div class="auth-divider"><span>or</span></div>
        <a class="auth-secondary-btn" href="index.php?page=login"><?=ui_icon('log-in')?> Already registered? Sign In</a>
      <?php endif; ?>
    </div>
  </div>
</main>
<?php else: ?>
<div class="portal-shell">
  <div class="sidebar-backdrop" id="sidebarBackdrop"></div>
  <aside class="app-sidebar" aria-label="Primary navigation">
    <a class="sidebar-brand" href="index.php?page=home">
      <?=brand_emblem_svg()?>
      <div class="brand-copy">
        <span class="brand-name">Community Shelf</span>
        <span class="brand-tagline">Borrow &amp; share nearby</span>
      </div>
    </a>
    <nav class="sidebar-nav">
      <?php foreach ($navItems as $idx => $item):
        $active = in_array($page, $item['match'], true);
        if ($me && $me['role'] === 'admin' && $item['page'] === 'admin-users') echo '<div class="sidebar-section-label">Administration</div>';
        if ($me && $me['role'] === 'admin' && $item['page'] === 'notifications') echo '<div class="sidebar-section-label">Account</div>';
      ?>
        <a class="sidebar-link <?=$active?'is-active':''?>" href="index.php?page=<?=e($item['page'])?>">
          <?=ui_icon($item['icon'])?>
          <span><?=e($item['label'])?></span>
          <?php if (!empty($item['badge'])): ?><span class="sidebar-badge"><?=e((string)$item['badge'])?></span><?php endif; ?>
        </a>
      <?php endforeach; ?>
    </nav>
    <?php if ($me): ?>
      <div class="sidebar-footer">
        <div class="sidebar-user-box">
          <span class="avatar-circle"><?=e($initials)?></span>
          <div class="min-w-0">
            <div class="fw-semibold small text-truncate"><?=e($me['name'])?></div>
            <div class="text-secondary text-truncate" style="font-size:.73rem;"><?=e(ucfirst($me['role']))?></div>
          </div>
        </div>
        <form method="post">
          <?php form_start(['action'=>'logout']); ?>
          <button class="btn btn-outline-secondary btn-sm w-100 d-inline-flex align-items-center justify-content-center gap-2"><?=ui_icon('log-out')?> Sign out</button>
        </form>
      </div>
    <?php endif; ?>
  </aside>

  <div class="portal-main">
    <header class="app-topbar">
      <div class="topbar-left">
        <button class="sidebar-toggle-btn d-lg-none" id="sidebarToggle" type="button" aria-label="Open navigation menu"><?=ui_icon('menu')?></button>
        <div class="topbar-context">
          <span>Community Shelf</span>
          <span>/</span>
          <strong><?=e($title)?></strong>
        </div>
      </div>
      <div class="topbar-right">
        <?php if ($me): $unread = unread_count((int)$me['user_id']); ?>
          <a class="topbar-bell" href="index.php?page=notifications" aria-label="Notifications">
            <?=ui_icon('bell')?>
            <?php if ($unread > 0): ?><span class="topbar-bell-count"><?=e((string)$unread)?></span><?php endif; ?>
          </a>
          <a class="topbar-user-pill" href="index.php?page=profile">
            <span class="avatar-circle"><?=e($initials)?></span>
            <span>Hi, <?=e($firstName)?></span>
          </a>
        <?php else: ?>
          <a class="btn btn-outline-secondary btn-sm" href="index.php?page=login">Sign in</a>
          <a class="btn btn-dark btn-sm" href="index.php?page=register">Join free</a>
        <?php endif; ?>
      </div>
    </header>

    <main class="portal-content">
<?php if (!empty($_SESSION['flash'])): $f=$_SESSION['flash']; unset($_SESSION['flash']); ?><div class="alert alert-<?=e($f['type'])?> alert-dismissible fade show mb-4" role="alert"><?=e($f['message'])?><button class="btn-close" data-bs-dismiss="alert"></button></div><?php endif; ?>
<?php if ($page==='home'): $featured=rows("SELECT i.*,c.category_name,u.name owner_name FROM items i JOIN categories c ON c.category_id=i.category_id JOIN users u ON u.user_id=i.owner_id WHERE i.availability='available' AND u.is_active=1 ORDER BY i.created_at DESC LIMIT 6"); $shelfData=array_map(static fn(array $i): array=>['id'=>(int)$i['item_id'],'name'=>$i['item_name'],'code'=>$i['item_code'],'category'=>$i['category_name'],'owner'=>$i['owner_name'],'location'=>$i['location'],'image'=>$i['image_path']],$featured); ?>
<section class="home-hero-wrapper">
  <div class="home-hero-card">
    <div class="row align-items-center g-4">
      <div class="col-lg-7">
        <span class="eyebrow">SHARED AROUND HERE</span>
        <h1>Need a ladder?<br><span class="text-green">Borrow one nearby.</span></h1>
        <p class="lead mt-2 mb-4">Find the things you need from people close by. Lend yours when someone else needs a hand.</p>
        <div class="d-flex flex-wrap gap-2">
          <a href="index.php?page=catalog" class="btn btn-dark btn-lg d-inline-flex align-items-center gap-2">Find something to borrow <?=ui_icon('arrow-right')?></a>
          <?php if(!$me): ?><a href="index.php?page=register" class="btn btn-outline-dark btn-lg">Share an item</a><?php else: ?><a href="index.php?page=add-item" class="btn btn-outline-dark btn-lg">Share an item</a><?php endif; ?>
        </div>
      </div>
      <div class="col-lg-5">
        <div class="shelf-scene" data-items="<?=e(json_encode($shelfData,JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_AMP))?>">
          <div class="shelf-back shelf-back-one"></div>
          <div class="shelf-back shelf-back-two"></div>
          <article class="shelf-feature" id="shelfFeature">
            <div class="shelf-photo" id="shelfPhoto"><span>+</span></div>
            <div class="shelf-info">
              <span class="eyebrow" id="shelfCategory"><?= $featured?e($featured[0]['category_name']):'YOUR COMMUNITY SHELF' ?></span>
              <h2 id="shelfName"><?= $featured?e($featured[0]['item_name']):'Something useful, close by' ?></h2>
              <p id="shelfMeta"><?= $featured?'Shared by '.e($featured[0]['owner_name']).' · '.e($featured[0]['location']):'List the first item and help get things moving.' ?></p>
            </div>
          </article>
          <div class="shelf-controls">
            <span id="shelfCount"><?= $featured?'1 of '.count($featured):'Be the first to share' ?></span>
            <?php if(count($featured)>1): ?><div class="d-flex gap-1"><button class="shelf-arrow" id="shelfPrev" type="button" aria-label="Previous shared item">←</button><button class="shelf-arrow" id="shelfNext" type="button" aria-label="Next shared item">→</button></div><?php endif; ?>
          </div>
          <?php if($featured): ?><a class="shelf-link" id="shelfLink" href="index.php?page=item&id=<?=(int)$featured[0]['item_id']?>">See this item <span aria-hidden="true">↗</span></a><?php else: ?><a class="shelf-link" href="index.php?page=<?= $me?'add-item':'register' ?>">Put the first thing on the shelf <span aria-hidden="true">↗</span></a><?php endif; ?>
        </div>
      </div>
    </div>
  </div>
  <div class="quick-dock">
    <a class="quick-dock-item" href="index.php?page=catalog"><span class="quick-dock-icon"><?=ui_icon('box')?></span><span>Browse</span></a>
    <a class="quick-dock-item" href="index.php?page=<?= $me?'add-item':'register' ?>"><span class="quick-dock-icon"><?=ui_icon('plus-circle')?></span><span>Share Item</span></a>
    <a class="quick-dock-item" href="index.php?page=<?= $me?'my-borrowings':'login' ?>"><span class="quick-dock-icon"><?=ui_icon('repeat')?></span><span>Borrowings</span></a>
    <a class="quick-dock-item" href="index.php?page=<?= $me?'requests':'login' ?>"><span class="quick-dock-icon"><?=ui_icon('inbox')?></span><span>Requests</span></a>
    <a class="quick-dock-item" href="index.php?page=<?= $me?'notifications':'login' ?>"><span class="quick-dock-icon"><?=ui_icon('bell')?></span><span>Alerts</span></a>
  </div>
</section>
<div class="row g-3 mb-5">
  <div class="col-md-6">
    <div class="feature-callout">
      <div class="feature-callout-icon"><?=ui_icon('shield')?></div>
      <div>
        <h3>More security, organization, and trust</h3>
        <p>Verified community members, unique item codes, and clear due dates on every loan.</p>
      </div>
    </div>
  </div>
  <div class="col-md-6">
    <div class="feature-callout">
      <div class="feature-callout-icon"><?=ui_icon('monitor')?></div>
      <div>
        <h3>Access from anywhere, whenever you need</h3>
        <p>Browse available resources, request tools nearby, and manage returns from one portal.</p>
      </div>
    </div>
  </div>
</div>
<div class="d-flex justify-content-between align-items-end mb-3"><div><span class="eyebrow">FROM YOUR COMMUNITY</span><h2 class="h3 mb-0 mt-1">Recently shared</h2></div><a href="index.php?page=catalog" class="text-decoration-none fw-semibold" style="color:var(--green-700);">See all resources →</a></div><div class="row row-cols-1 row-cols-md-2 row-cols-lg-3 g-4"><?php foreach($featured as $i) item_card($i); if(!$featured): ?><div class="col-12"><div class="empty-state">No resources listed yet. Be the first to share one.</div></div><?php endif; ?></div>
<?php elseif($page==='catalog'): $q=trim((string)($_GET['q']??'')); $cat=(int)($_GET['category']??0); $availability=(string)($_GET['availability']??'available'); $loc=trim((string)($_GET['location']??'')); $where=[];$params=[]; if($q!==''){$where[]='(i.item_name LIKE ? OR i.description LIKE ?)';$params[]="%$q%";$params[]="%$q%";} if($cat){$where[]='i.category_id=?';$params[]=$cat;} if(in_array($availability,['available','unavailable','borrowed'],true)){$where[]='i.availability=?';$params[]=$availability;} if($loc!==''){$where[]='i.location LIKE ?';$params[]="%$loc%";} $where[]='u.is_active=1'; $items=rows('SELECT i.*,c.category_name,u.name owner_name FROM items i JOIN categories c ON c.category_id=i.category_id JOIN users u ON u.user_id=i.owner_id WHERE '.implode(' AND ',$where).' ORDER BY i.created_at DESC',$params); $cats=rows('SELECT * FROM categories ORDER BY category_name'); ?>
<header class="page-heading"><div><span class="eyebrow">THE COMMUNITY SHELF</span><h1>Browse resources</h1><p>Find something useful nearby, shared by a neighbor.</p></div><?php if($me): ?><a class="btn btn-dark d-inline-flex align-items-center gap-2" href="index.php?page=add-item"><?=ui_icon('plus-circle')?> Share an item</a><?php endif; ?></header>
<div class="filter-pills">
  <?php foreach(['available'=>'Available','borrowed'=>'Borrowed','unavailable'=>'Unavailable','all'=>'All items'] as $val=>$lbl): ?>
    <a class="filter-pill <?=$availability===$val?'is-active':''?>" href="index.php?<?=e(http_build_query(['page'=>'catalog','q'=>$q,'category'=>$cat,'availability'=>$val,'location'=>$loc]))?>"><?=e($lbl)?></a>
  <?php endforeach; ?>
</div>
<form class="filter-panel row g-2 mb-4"><input type="hidden" name="page" value="catalog"><div class="col-md-4"><div class="input-icon-group"><span class="input-icon-left"><?=ui_icon('search')?></span><input class="form-control" name="q" value="<?=e($q)?>" placeholder="Search names or keywords"></div></div><div class="col-md-3"><select class="form-select" name="category"><option value="0">All categories</option><?php foreach($cats as $c): ?><option value="<?=$c['category_id']?>" <?=$cat===$c['category_id']?'selected':''?>><?=e($c['category_name'])?></option><?php endforeach; ?></select></div><div class="col-md-2"><select class="form-select" name="availability"><option value="available" <?=$availability==='available'?'selected':''?>>Available</option><option value="borrowed" <?=$availability==='borrowed'?'selected':''?>>Borrowed</option><option value="unavailable" <?=$availability==='unavailable'?'selected':''?>>Unavailable</option><option value="all" <?=$availability==='all'?'selected':''?>>All items</option></select></div><div class="col-md-2"><input class="form-control" name="location" value="<?=e($loc)?>" placeholder="Pickup area"></div><div class="col-md-1 d-grid"><button class="btn btn-dark">Go</button></div></form><div class="row row-cols-1 row-cols-md-2 row-cols-lg-3 g-4"><?php foreach($items as $i) item_card($i); if(!$items): ?><div class="col-12"><div class="empty-state">No matching resources. Try changing your filters.</div></div><?php endif; ?></div>
<?php elseif($page==='item'): $i=one('SELECT i.*,c.category_name,u.name owner_name,u.address owner_address FROM items i JOIN categories c ON c.category_id=i.category_id JOIN users u ON u.user_id=i.owner_id WHERE i.item_id=?',[(int)($_GET['id']??0)]); if(!$i): ?><div class="empty-state">This resource could not be found.</div><?php else: ?><div class="panel p-4 p-lg-5"><div class="row g-4 g-lg-5 align-items-center"><div class="col-lg-6"><?php if($i['image_path']): ?><img class="detail-image" src="<?=e($i['image_path'])?>" alt="<?=e($i['item_name'])?>"><?php else: ?><div class="detail-image placeholder-art"><span>+</span></div><?php endif; ?></div><div class="col-lg-6"><span class="eyebrow"><?=e($i['category_name'])?></span><h1 class="display-6 mt-2"><?=e($i['item_name'])?></h1><div class="d-flex flex-wrap align-items-center gap-2 mt-2"><span class="item-code mb-0">Item code · <?=e($i['item_code'])?></span><?=status_badge($i['availability'])?></div><p class="mt-4 text-secondary" style="line-height:1.65;"><?=nl2br(e($i['description']))?></p><div class="detail-facts mt-4"><div><span>Shared by</span><strong><?=e($i['owner_name'])?></strong></div><div><span>Pickup area</span><strong><?=e($i['location'])?></strong></div></div><?php if($me && (int)$me['user_id']!==(int)$i['owner_id'] && $i['availability']==='available'): ?><form method="post" class="mt-4"><?php form_start(['action'=>'request_item','item_id'=>$i['item_id']]); ?><button class="btn btn-dark btn-lg">Request to borrow</button></form><?php elseif(!$me): ?><a class="btn btn-dark btn-lg mt-4" href="index.php?page=login">Sign in to request</a><?php endif; ?></div></div></div><?php endif; ?>
<?php elseif($page==='dashboard'): $u=require_login(); if($u['role']==='admin') go('admin-dashboard'); $stats=[]; foreach(['my items'=>['SELECT COUNT(*) FROM items WHERE owner_id=?',[$u['user_id']],'box'],'open requests'=>["SELECT COUNT(*) FROM borrow_requests WHERE borrower_id=? AND status='Pending'",[$u['user_id']],'inbox'],'active loans'=>["SELECT COUNT(*) FROM borrowings b JOIN borrow_requests r ON r.request_id=b.request_id WHERE r.borrower_id=? AND b.status IN ('Active','Overdue')",[$u['user_id']],'repeat']] as $label=>$cfg){$s=$pdo->prepare($cfg[0]);$s->execute($cfg[1]);$stats[$label]=['value'=>$s->fetchColumn(),'icon'=>$cfg[2]];} $notices=rows('SELECT * FROM notifications WHERE user_id=? ORDER BY date_created DESC LIMIT 5',[$u['user_id']]); ?>
<div class="page-heading"><div><span class="eyebrow">YOUR COMMUNITY SPACE</span><h1>Hello, <?=e(explode(' ',$u['name'])[0])?>.</h1><p>Here’s what’s happening with your shared resources.</p></div><a class="btn btn-dark d-inline-flex align-items-center gap-2" href="index.php?page=add-item"><?=ui_icon('plus-circle')?> Add a resource</a></div><div class="row g-3 mb-4"><?php foreach($stats as $label=>$meta): ?><div class="col-md-4"><div class="stat-card"><div class="stat-icon-box"><?=ui_icon($meta['icon'])?></div><div><span><?=e(ucfirst($label))?></span><strong><?=e($meta['value'])?></strong></div></div></div><?php endforeach; ?></div><div class="row g-4"><div class="col-lg-7"><div class="panel p-4"><div class="d-flex justify-content-between align-items-center mb-3"><h2 class="h5 mb-0">Recent notifications</h2><a class="small" href="index.php?page=notifications">View all</a></div><?php foreach($notices as $n): ?><div class="notice-row"><span class="notice-dot <?=$n['is_read']?'read':''?>"></span><div><?=e($n['message'])?><div class="small text-secondary mt-1"><?=e(date_label($n['date_created']))?></div></div></div><?php endforeach; if(!$notices): ?><div class="empty-state">Updates from your community will appear here.</div><?php endif; ?></div></div><div class="col-lg-5"><div class="panel p-4"><h2 class="h5 mb-3">Quick links</h2><div class="d-grid gap-2"><a class="btn btn-outline-dark text-start d-flex align-items-center gap-2" href="index.php?page=catalog"><?=ui_icon('box')?> Browse resources</a><a class="btn btn-outline-dark text-start d-flex align-items-center gap-2" href="index.php?page=add-item"><?=ui_icon('plus-circle')?> List something to share</a><a class="btn btn-outline-dark text-start d-flex align-items-center gap-2" href="index.php?page=my-borrowings"><?=ui_icon('repeat')?> View borrowing activity</a></div></div></div></div>
<?php elseif($page==='my-items'): $u=require_login(); $items=rows('SELECT i.*,c.category_name,u.name owner_name FROM items i JOIN categories c ON c.category_id=i.category_id JOIN users u ON u.user_id=i.owner_id WHERE i.owner_id=? ORDER BY i.created_at DESC',[$u['user_id']]); ?><div class="page-heading"><div><span class="eyebrow">YOUR CONTRIBUTION</span><h1>My listings</h1><p>Manage the resources you’re sharing.</p></div><a class="btn btn-dark d-inline-flex align-items-center gap-2" href="index.php?page=add-item"><?=ui_icon('plus-circle')?> Add a resource</a></div><div class="row row-cols-1 row-cols-md-2 row-cols-lg-3 g-4"><?php foreach($items as $i): ?><div class="col"><div class="card item-card h-100"><?php if($i['image_path']): ?><img class="card-img-top item-image" src="<?=e($i['image_path'])?>" alt=""><?php else: ?><div class="item-image placeholder-art"><span>+</span></div><?php endif; ?><div class="card-body d-flex flex-column"><div class="d-flex justify-content-between align-items-center mb-2"><span class="eyebrow"><?=e($i['category_name'])?></span><?=status_badge($i['availability'])?></div><div class="item-code">Code · <?=e($i['item_code'])?></div><h2 class="h5 mt-1 mb-1"><?=e($i['item_name'])?></h2><p class="small text-secondary mb-3"><?=e($i['location'])?></p><div class="d-flex flex-wrap gap-2 mt-auto"><a class="btn btn-sm btn-outline-dark" href="index.php?page=edit-item&id=<?=$i['item_id']?>">Edit</a><form method="post"><?php form_start(['action'=>'availability','item_id'=>$i['item_id'],'availability'=>$i['availability']==='available'?'unavailable':'available']); ?><button class="btn btn-sm btn-outline-dark">Set <?=$i['availability']==='available'?'unavailable':'available'?></button></form><?php if($i['availability']!=='borrowed'): ?><form method="post" onsubmit="return confirm('Remove this listing?')"><?php form_start(['action'=>'delete_item','item_id'=>$i['item_id']]); ?><button class="btn btn-sm btn-outline-danger">Remove</button></form><?php endif; ?></div></div></div></div><?php endforeach; if(!$items): ?><div class="col-12"><div class="empty-state">You haven’t listed anything yet. <a href="index.php?page=add-item">Add your first resource</a>.</div></div><?php endif; ?></div>
<?php elseif(in_array($page,['add-item','edit-item'],true)): $u=require_login(); $editing=$page==='edit-item'; $item=$editing?one('SELECT * FROM items WHERE item_id=?'.($u['role']==='admin'?'':' AND owner_id=?'),$u['role']==='admin'?[(int)($_GET['id']??0)]:[(int)($_GET['id']??0),$u['user_id']]):null; if($editing && !$item): ?><div class="alert alert-warning">Listing not found or you don’t have access to it.</div><?php else: $cats=rows('SELECT * FROM categories ORDER BY category_name'); ?><div class="auth-wrap"><div class="auth-card wide"><span class="eyebrow">SHARE SOMETHING USEFUL</span><h1 class="h2 mt-2"><?=$editing?'Edit resource':'List a resource'?></h1><form method="post" enctype="multipart/form-data" class="vstack gap-3 mt-3"><?php form_start(['action'=>'save_item','item_id'=>$item['item_id']??0]); ?><label class="small fw-medium">Item name<input class="form-control mt-1" name="item_name" maxlength="140" value="<?=e($item['item_name']??'')?>" required></label><label class="small fw-medium">Category<select class="form-select mt-1" name="category_id" required><?php foreach($cats as $c): ?><option value="<?=$c['category_id']?>" <?=isset($item)&&$item['category_id']==$c['category_id']?'selected':''?>><?=e($c['category_name'])?></option><?php endforeach; ?></select></label><label class="small fw-medium">Description<textarea class="form-control mt-1" name="description" rows="4" required><?=e($item['description']??'')?></textarea></label><label class="small fw-medium">Pickup location<input class="form-control mt-1" name="location" value="<?=e($item['location']??$u['address'])?>" required></label><label class="small fw-medium">Photo <input class="form-control mt-1" type="file" name="image" accept="image/jpeg,image/png,image/webp"><small class="text-secondary">Optional · JPG, PNG, or WEBP · up to 4 MB</small></label><button class="btn btn-dark btn-lg">Save listing</button></form></div></div><?php endif; ?>
<?php elseif($page==='my-borrowings'): $u=require_login(); $list=rows('SELECT r.*,i.item_name,i.item_code,i.location,i.owner_id,o.name owner_name,b.borrowing_id,b.borrow_date,b.due_date,b.return_date,b.status borrowing_status,fn_overdue_days(b.due_date,b.return_date,b.status) overdue_days FROM borrow_requests r JOIN items i ON i.item_id=r.item_id JOIN users o ON o.user_id=i.owner_id LEFT JOIN borrowings b ON b.request_id=r.request_id WHERE r.borrower_id=? ORDER BY r.request_date DESC',[$u['user_id']]); ?><div class="page-heading"><div><span class="eyebrow">YOUR LOANS</span><h1>My borrowings</h1><p>Request updates, due dates, and return history.</p></div><a class="btn btn-dark" href="index.php?page=catalog">Browse resources</a></div><div class="panel table-responsive"><table class="table align-middle"><thead><tr><th>Resource</th><th>Owner</th><th>Request</th><th>Borrowed</th><th>Due</th><th>Loan status</th><th></th></tr></thead><tbody><?php foreach($list as $r): ?><tr><td><a href="index.php?page=item&id=<?=$r['item_id']?>"><?=e($r['item_name'])?></a><div class="item-code">Code · <?=e($r['item_code'])?></div></td><td><?=e($r['owner_name'])?></td><td><?=status_badge($r['status'])?></td><td><?=date_label($r['borrow_date'])?></td><td><?=date_label($r['due_date'])?></td><td><?=$r['borrowing_status']?status_badge($r['borrowing_status']):'—'?><?php if((int)$r['overdue_days']>0 && $r['borrowing_status']!=='Returned'): ?><div class="small text-danger mt-1"><?=(int)$r['overdue_days']?>d overdue</div><?php endif; ?></td><td><?php if($r['status']==='Pending'): ?><form method="post"><?php form_start(['action'=>'cancel_request','request_id'=>$r['request_id']]); ?><button class="btn btn-sm btn-outline-secondary">Cancel</button></form><?php endif; ?></td></tr><?php endforeach; if(!$list): ?><tr><td colspan="7" class="text-center py-5 text-secondary">No borrowing activity yet. <a href="index.php?page=catalog">Browse resources</a>.</td></tr><?php endif; ?></tbody></table></div>
<?php elseif($page==='requests'): $u=require_login(); $list=rows("SELECT r.*,i.item_name,i.item_code,u.name borrower_name,b.borrow_date,b.due_date,b.status borrowing_status FROM borrow_requests r JOIN items i ON i.item_id=r.item_id JOIN users u ON u.user_id=r.borrower_id LEFT JOIN borrowings b ON b.request_id=r.request_id WHERE i.owner_id=? AND (r.status='Pending' OR b.status IN ('Active','Overdue')) ORDER BY r.request_date",[$u['user_id']]); ?><div class="page-heading"><div><span class="eyebrow">YOUR SHARED RESOURCES</span><h1>Requests &amp; returns</h1><p>Review new requests and confirm when a borrowed item comes back.</p></div></div><div class="panel table-responsive"><table class="table align-middle"><thead><tr><th>Resource</th><th>Borrower</th><th>Requested</th><th>Due date</th><th>Action</th></tr></thead><tbody><?php foreach($list as $r): ?><tr><td><?=e($r['item_name'])?><div class="item-code">Code · <?=e($r['item_code'])?></div></td><td><?=e($r['borrower_name'])?></td><td><?=date_label($r['request_date'])?></td><td><?php if($r['status']==='Pending'): ?>—<?php else: ?><?=date_label($r['due_date'])?> · <?=status_badge($r['borrowing_status'])?><?php endif; ?></td><td><?php if($r['status']==='Pending'): ?><form method="post" class="d-flex gap-2"><?php form_start(['action'=>'request_decision','request_id'=>$r['request_id']]); ?><input class="form-control form-control-sm" type="date" name="due_date" min="<?=date('Y-m-d')?>" value="<?=date('Y-m-d',strtotime('+14 days'))?>"><button class="btn btn-sm btn-success" name="decision" value="Approved">Approve</button><button class="btn btn-sm btn-outline-danger" name="decision" value="Rejected">Reject</button></form><?php else: ?><form method="post"><?php form_start(['action'=>'return_item','request_id'=>$r['request_id']]); ?><button class="btn btn-sm btn-outline-success">Confirm return</button></form><?php endif; ?></td></tr><?php endforeach; if(!$list): ?><tr><td colspan="5" class="text-center py-5 text-secondary">No pending requests or active loans.</td></tr><?php endif; ?></tbody></table></div>
<?php elseif($page==='notifications'): $u=require_login(); $list=rows('SELECT * FROM notifications WHERE user_id=? ORDER BY date_created DESC',[$u['user_id']]); ?><div class="page-heading"><div><span class="eyebrow">STAY IN THE LOOP</span><h1>Notifications</h1><p>Updates about requests, loans, and returns.</p></div><form method="post"><?php form_start(['action'=>'mark_read','all'=>1]); ?><button class="btn btn-outline-dark">Mark all as read</button></form></div><div class="panel p-2"><?php foreach($list as $n): ?><div class="notice-row px-3"><span class="notice-dot <?=$n['is_read']?'read':''?>"></span><div class="flex-grow-1"><?=e($n['message'])?><div class="small text-secondary mt-1"><?=e(date_label($n['date_created']))?></div></div><?php if(!$n['is_read']): ?><form method="post"><?php form_start(['action'=>'mark_read','notification_id'=>$n['notification_id']]); ?><button class="btn btn-sm btn-outline-secondary">Mark read</button></form><?php endif; ?></div><?php endforeach; if(!$list): ?><div class="empty-state">You’re all caught up. New updates will show here.</div><?php endif; ?></div>
<?php elseif($page==='profile'): $u=require_login(); ?><div class="page-heading"><div><span class="eyebrow">YOUR ACCOUNT</span><h1>My profile</h1><p>Manage your account details and pickup address.</p></div></div><div class="row g-4 align-items-start"><div class="col-lg-4"><div class="panel p-4 text-center"><div class="profile-avatar-lg"><?=e($initials)?></div><h2 class="h5 mb-1"><?=e($u['name'])?></h2><p class="small text-secondary mb-3"><?=e(ucfirst($u['role']))?> · <?=e($u['address'])?></p><?=status_badge('Active')?></div></div><div class="col-lg-8"><div class="panel p-4"><div class="profile-tabs"><span class="profile-tab-active">Personal Information</span></div><form method="post" class="vstack gap-3"><?php form_start(['action'=>'save_profile']); ?><label class="small fw-medium">Full name<input class="form-control mt-1" name="name" value="<?=e($u['name'])?>" required></label><label class="small fw-medium">Email address<input class="form-control mt-1" value="<?=e($u['email'])?>" disabled><small class="text-secondary">Contact your administrator to change your email.</small></label><label class="small fw-medium">Address or pickup location<input class="form-control mt-1" name="address" value="<?=e($u['address'])?>" required></label><div><button class="btn btn-dark">Save profile</button></div></form></div></div></div>
<?php elseif(str_starts_with($page,'admin-')): require_admin(); include __DIR__.'/includes/admin-page.php'; ?>
<?php else: ?><div class="empty-state">Page not found. <a href="index.php">Return home</a>.</div><?php endif; ?>
    </main>
    <footer class="site-footer"><div class="d-flex flex-column flex-md-row justify-content-between gap-2"><span><strong>Community Shelf</strong> · Neighbors helping neighbors.</span><span class="small">Community Resource Borrowing &amp; Sharing</span></div></footer>
  </div>
</div>
<?php endif; ?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script><script src="assets/js/site.js?v=community-shelf-ui-5"></script></body></html>
