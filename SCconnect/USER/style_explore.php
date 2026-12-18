<style>
:root{--primary:#800020;--primary-dark:#570018;--primary-accent:#A63D55;--soft:#F5E8EC;--soft-2:#EED5DD;--bg:#F5F5F7;--surface:#FFFFFF;--text:#333333;--muted:#6E6569;--border:#E5DADF;--header:88px;--sidebar:265px}
*{box-sizing:border-box}
html{scroll-behavior:smooth}
body{margin:0;background:radial-gradient(circle at 92% 4%,rgba(128,0,32,.05),transparent 36%),var(--bg);color:var(--text);font-family:'Plus Jakarta Sans',Arial,sans-serif;-webkit-font-smoothing:antialiased;overflow-x:hidden}
a{color:inherit;text-decoration:none}
button,input,textarea,select{font:inherit}
button{cursor:pointer}
.bi{line-height:1}

/* Topbar */
.topbar{height:var(--header);position:sticky;top:0;z-index:50;display:grid;grid-template-columns:var(--sidebar) minmax(180px,1fr) auto;align-items:center;gap:24px;padding:0 28px 0 30px;background:rgba(255,255,255,.97);backdrop-filter:blur(8px);border-top:3px solid var(--primary);border-bottom:1px solid var(--border);box-shadow:0 4px 20px rgba(128,0,32,.05)}
.brand img{display:block;width:190px;max-width:95%;height:50px;object-fit:contain;object-position:left center}
.header-search{width:min(100%,580px);height:46px;margin:auto;display:flex;align-items:center;gap:12px;padding:0 17px;border:1px solid var(--border);border-radius:14px;background:var(--bg);transition:.2s}
.header-search:focus-within{border-color:var(--primary);background:#fff;box-shadow:0 0 0 3px rgba(128,0,32,.10)}
.header-search input{flex:1;min-width:0;border:0;outline:0;background:transparent;font-size:13px;color:var(--text)}
.header-search i{font-size:18px;color:var(--primary)}
.header-actions{display:flex;align-items:center;gap:14px}
.icon-btn{position:relative;border:0;background:transparent;font-size:21px;width:40px;height:40px;display:grid;place-items:center;border-radius:10px;color:var(--text);text-decoration:none;cursor:pointer;transition:.2s}
.icon-btn:hover,.user-summary:hover{background:var(--soft);color:var(--primary)}
.notif-count{position:absolute;top:2px;right:2px;background:#c31c2a;color:#fff;border-radius:50%;font-size:10px;font-weight:800;min-width:17px;height:17px;display:grid;place-items:center;padding:0 4px}
.user-summary{display:flex;align-items:center;gap:12px;text-decoration:none;color:inherit;padding:5px 8px;border-radius:12px;transition:.2s}
.avatar{width:44px;height:44px;border-radius:50%;background:#dedee2;display:grid;place-items:center;color:#888;overflow:hidden;flex:none}
.avatar img{width:100%;height:100%;object-fit:cover;object-position:center 25%}
.user-info{display:grid;gap:2px;font-size:12px;min-width:110px}
.user-info strong{font-size:13px;font-weight:700;white-space:nowrap}
.user-info small{font-size:11px;color:var(--muted)}
.popup-anchor{position:relative}
.popover{display:none;position:absolute;top:calc(100% + 12px);right:0;min-width:230px;max-width:90vw;background:var(--surface);padding:14px;border:1px solid var(--border);border-radius:14px;box-shadow:0 14px 40px rgba(0,0,0,.14);z-index:90}
.popover.open{display:block}
.popover h3{margin:0 0 8px;font-size:13px;color:var(--muted);text-transform:uppercase;letter-spacing:.4px}
.popover a,.popover button{display:flex;align-items:center;gap:10px;width:100%;padding:9px 10px;border:0;border-radius:8px;background:transparent;text-align:left;font-size:13px;color:var(--text)}
.popover a:hover,.popover button:hover{background:var(--soft);color:var(--primary)}
.mobile-toggle{display:none}

/* Sidebar */
.sidebar{position:fixed;top:var(--header);bottom:0;left:0;width:var(--sidebar);padding:32px 18px 23px;background:var(--surface);border-right:1px solid var(--border);display:flex;flex-direction:column;z-index:65;overflow-y:auto}
.side-menu{display:flex;flex-direction:column;gap:8px}
.side-link{display:flex;align-items:center;gap:20px;min-height:52px;padding:0 22px;border-radius:12px;font-size:14px;font-weight:700;color:#2b2327;transition:.2s}
.side-link i{width:26px;font-size:23px;text-align:center}
.side-link:hover,.side-link.active{background:linear-gradient(90deg,var(--soft) 0%,var(--soft-2) 100%);color:var(--primary)}
.side-link.active{font-weight:800;box-shadow:inset 3.5px 0 0 var(--primary)}
.side-bottom{margin-top:auto;padding-top:24px}
.sidebar-backdrop{display:none}

/* Main Content */
.main{margin-left:var(--sidebar);min-height:calc(100vh - var(--header));padding:34px clamp(20px,4vw,56px) 60px}
.content-inner{max-width:1180px;margin:auto}
.page-title{margin:0;font-size:clamp(26px,2.8vw,32px);letter-spacing:-1px;font-weight:800;color:#241118}
.page-subtitle{margin:6px 0 24px;color:var(--muted);font-size:14px}

/* Explore Club Filters */
.filters{display:flex;gap:12px;flex-wrap:wrap;margin:0 0 22px}
.filter{padding:8px 22px;border:1px solid #dec9d0;border-radius:999px;background:var(--surface);color:var(--text);font-size:13px;font-weight:600;transition:.2s}
.filter:hover{border-color:var(--primary);color:var(--primary);background:var(--soft)}
.filter.active{background:linear-gradient(135deg,#800020 0%,#A63D55 100%);border-color:var(--primary);color:#fff;box-shadow:0 6px 16px rgba(128,0,32,.22)}

/* Explore Club Grid & Bendera Slot */
.club-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:20px}
.club-card{position:relative;background:var(--surface);border:1px solid var(--border);border-radius:18px;box-shadow:0 6px 22px rgba(128,0,32,.045);display:flex;flex-direction:column;overflow:hidden;transition:.22s}
.club-card:hover{transform:translateY(-4px);box-shadow:0 14px 30px rgba(128,0,32,.11);border-color:#A63D55}
.club-card-link{display:flex;flex-direction:column;flex:1;height:100%}
.club-card-image{position:relative;height:152px;width:100%;background:#f3f3f6;border-bottom:1px solid var(--border);overflow:hidden;display:flex;align-items:center;justify-content:center}
.club-card-image img{width:100%;height:100%;object-fit:cover;object-position:center;display:block;transition:transform .25s ease}
.club-card:hover .club-card-image img{transform:scale(1.03)}
.club-card-fallback{width:100%;height:100%;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:6px;padding:12px;text-align:center}
.club-card-fallback .fallback-badge{width:60px;height:60px;border-radius:50%;background:rgba(255,255,255,.88);display:grid;place-items:center;font-size:27px;color:var(--primary);box-shadow:0 4px 12px rgba(0,0,0,.06)}
.club-card-fallback span{font-size:11px;font-weight:700;color:#4f505c}
.save-club-btn{position:absolute;top:10px;right:10px;z-index:4;width:34px;height:34px;border-radius:10px;border:1px solid rgba(0,0,0,.08);background:rgba(255,255,255,.94);backdrop-filter:blur(4px);color:#555;display:grid;place-items:center;font-size:15px;box-shadow:0 2px 8px rgba(0,0,0,.12);transition:.2s}
.save-club-btn:hover{color:var(--primary);border-color:var(--primary);transform:scale(1.06)}
.save-club-btn.saved{background:var(--primary);border-color:var(--primary);color:#fff}
.club-card-body{padding:16px 20px 18px;display:flex;flex-direction:column;flex:1}
.club-card h2{font-size:18px;font-weight:800;margin:0 0 3px;letter-spacing:-.3px}
.club-card .category{font-size:13px;color:var(--primary);font-weight:600;margin:0 0 8px}
.club-card .desc{font-size:13px;color:#555;line-height:1.5;margin:0 0 10px;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden;min-height:39px}
.club-card .members{font-size:12px;color:#666;margin:0 0 14px}
.outline-btn{margin-top:auto;text-align:center;border:1.5px solid var(--primary);border-radius:10px;color:var(--primary);padding:9px 14px;font-size:13px;font-weight:700;display:flex;align-items:center;justify-content:center;gap:10px;transition:.2s}
.outline-btn:hover,.club-card:hover .outline-btn{background:var(--primary);color:#fff}

/* Detail Club Page */
.gallery{display:grid;grid-template-columns:2fr 1fr 1fr;grid-template-rows:98px 98px;gap:12px;margin-bottom:16px}
.gallery-main{grid-row:1/3;grid-column:1/2}
.gallery-item{position:relative;width:100%;height:100%;min-height:0;border:1px solid var(--border);border-radius:15px;overflow:hidden;background:#f5f5f7}
.gallery img{width:100%;height:100%;object-fit:cover;object-position:center 35%;display:block}
.gallery-placeholder{width:100%;height:100%;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:5px;color:#9a9ca8;font-size:24px;padding:8px;text-align:center;background:#f7f7fa}
.gallery-placeholder small{font-size:10.5px;font-weight:600;color:#8e909c}
.detail-top{display:flex;align-items:center;gap:22px;margin:12px 0 16px;flex-wrap:wrap}
.club-logo{width:112px;height:112px;border-radius:50%;border:4px solid #e7c34e;background:#ffffff;display:grid;place-items:center;overflow:hidden;color:var(--primary);font-size:44px;flex:none;box-shadow:0 4px 14px rgba(0,0,0,.06)}
.club-logo img{width:100%;height:100%;object-fit:contain;object-position:center;padding:8px;display:block}
.club-heading h1{font-size:clamp(24px,2.8vw,30px);margin:0 0 4px;font-weight:800;letter-spacing:-.5px}
.club-heading p{margin:0;font-size:15px;color:var(--muted)}
.detail-actions-wrap{margin-left:auto;display:flex;align-items:center;gap:12px;flex-wrap:wrap}
.detail-action{background:var(--primary);color:#fff;padding:13px 30px;border-radius:25px;font-weight:700;font-size:14px;box-shadow:0 3px 8px rgba(143,11,39,.22);transition:.2s;display:inline-flex;align-items:center;gap:8px}
.detail-action:hover,.primary-btn:hover{background:var(--primary-dark)}
.btn-bookmark-detail{display:inline-flex;align-items:center;gap:8px;padding:12px 20px;border-radius:25px;border:1.5px solid var(--border);background:var(--surface);color:var(--text);font-size:13px;font-weight:700;transition:.2s}
.btn-bookmark-detail:hover{border-color:var(--primary);color:var(--primary)}
.btn-bookmark-detail.saved{background:var(--soft);border-color:var(--primary);color:var(--primary)}
.detail-tabs{display:flex;gap:12px;margin:14px 0 18px;border-bottom:2px solid var(--border)}
.detail-tabs a{padding:12px 22px;font-weight:700;font-size:14px;border-radius:10px 10px 0 0;transition:.2s;white-space:nowrap}
.detail-tabs a.active{background:var(--primary);color:#fff}
.detail-columns{display:grid;grid-template-columns:1.45fr .95fr;gap:18px;align-items:stretch}
.panel{background:var(--surface);border:1px solid var(--border);border-radius:16px;padding:22px;box-shadow:0 6px 22px rgba(143,11,39,.04)}
.panel h2{font-size:19px;margin:0 0 10px;font-weight:800}
.panel p{font-size:15px;line-height:1.7;margin:0}
.tag-list{display:flex;gap:10px;flex-wrap:wrap;margin-top:20px}
.tag{background:#ececf0;border-radius:8px;padding:7px 14px;color:#555;font-size:13px;font-weight:600}
.schedule-line{display:flex;align-items:center;gap:12px;margin:12px 0;font-size:14px}
.schedule-line i{font-size:21px;color:var(--primary);width:22px;text-align:center}
.club-stats{display:flex;justify-content:space-between;gap:16px;margin-top:26px;padding-top:16px;border-top:1px solid var(--border);flex-wrap:wrap}
.club-stats div{display:flex;gap:10px;align-items:center}
.club-stats i{font-size:23px;color:var(--primary)}
.club-stats span{display:grid;font-size:13px}
.club-stats small{color:var(--muted)}

/* Pendaftaran Page */
.back-link{display:inline-flex;align-items:center;gap:10px;color:var(--primary);font-weight:700;margin:0 0 24px}
.steps{display:flex;align-items:center;gap:10px;margin:26px 0 32px;flex-wrap:wrap}
.step{display:flex;align-items:center;gap:10px;font-weight:700}
.step-num{width:42px;height:42px;border-radius:50%;background:#e4e4ea;display:grid;place-items:center;font-size:18px}
.step.active .step-num{background:var(--primary);color:#fff}
.step.active{color:var(--primary)}
.step-arrow{color:#888;font-size:22px}
.registration-layout{display:grid;grid-template-columns:minmax(0,1fr) 325px;gap:40px;align-items:start}
.form-grid{display:grid;grid-template-columns:1fr 1fr;gap:20px 30px}
.field label{display:block;margin:0 0 6px 4px;color:#666;font-weight:700;font-size:13px}
.field input,.field textarea{width:100%;border:1px solid #c5c5cf;border-radius:10px;background:#f4f4f7;padding:12px 15px;outline-color:var(--primary);color:var(--text)}
.field textarea{height:140px;resize:vertical;background:var(--surface)}
.field.full{grid-column:1/-1;margin-top:12px}
.club-summary{background:var(--surface);border:1px solid var(--border);border-radius:18px;padding:16px;box-shadow:0 3px 10px rgba(0,0,0,.04)}
.summary-image{height:150px;border:1px solid var(--border);border-radius:14px;overflow:hidden;background:#f5f5f7}
.summary-image img{width:100%;height:100%;object-fit:cover}
.club-summary h2{font-size:24px;margin:14px 4px 4px;font-weight:800}
.club-summary p{margin:0 4px 10px;color:var(--muted);font-size:13px}
.club-summary .schedule-title{font-size:17px;font-weight:800;margin:28px 4px 10px}
.summary-line{display:flex;gap:12px;align-items:center;margin:10px 4px;font-size:14px}
.summary-line i{font-size:20px;color:var(--primary)}
.form-actions{display:flex;gap:14px;justify-content:flex-end;margin-top:22px}
.secondary-btn,.primary-btn{border-radius:10px;padding:11px 22px;border:1px solid #c5c5cf;background:var(--surface);color:var(--primary);cursor:pointer;font-weight:700;text-decoration:none;display:inline-flex;align-items:center;justify-content:center;gap:8px;transition:.2s}
.primary-btn{background:var(--primary);color:#fff;border-color:var(--primary);min-width:170px}

/* Notifikasi Page */
.notif-header{display:flex;align-items:flex-start;justify-content:space-between;gap:16px;flex-wrap:wrap;margin-bottom:24px}
.notif-header h1{margin:0 0 6px;font-size:32px;font-weight:800;letter-spacing:-1px}
.notif-header p{margin:0;color:var(--muted);font-size:14px}
.mark-all-btn{border:0;background:transparent;color:var(--text);font-size:14px;font-weight:700;display:inline-flex;align-items:center;gap:8px;cursor:pointer;padding:8px 12px;border-radius:8px;transition:.2s}
.mark-all-btn:hover{background:var(--soft);color:var(--primary)}
.mark-all-btn i{font-size:18px}
.notif-tabs{display:flex;gap:12px;flex-wrap:wrap;margin-bottom:28px}
.notif-tab{border:0;border-radius:10px;padding:12px 24px;background:#e5e5ea;color:#333;font-size:14px;font-weight:700;cursor:pointer;transition:.2s}
.notif-tab:hover{background:#d5d5db}
.notif-tab.active{background:var(--primary);color:#fff}
.notif-list{display:flex;flex-direction:column;gap:14px}
.notif-item{display:flex;align-items:center;gap:20px;background:var(--surface);border:1px solid var(--border);border-radius:14px;padding:18px 24px;text-decoration:none;color:inherit;transition:.2s;position:relative}
.notif-item:hover{border-color:#d9aab5;box-shadow:0 6px 18px rgba(0,0,0,.05);transform:translateY(-2px)}
.notif-item.read{opacity:0.8}
.notif-icon-circle{width:50px;height:50px;border-radius:50%;display:grid;place-items:center;flex-shrink:0;color:#fff;font-size:22px}
.notif-icon-circle.green{background:#198754}
.notif-icon-circle.red{background:var(--primary)}
.notif-icon-circle.success{background:#198754}
.notif-icon-circle.primary{background:var(--primary)}
.notif-body{flex:1;min-width:0}
.notif-body h3{margin:0 0 5px;font-size:16px;font-weight:800}
.notif-body p{margin:0 0 5px;font-size:13px;color:var(--muted)}
.notif-body small{font-size:12px;color:#999}
.notif-unread-dot{width:10px;height:10px;border-radius:50%;background:var(--primary);flex-shrink:0}
.notif-item.read .notif-unread-dot{display:none}

/* Profile & Edit Profile Page */
.profile-banner{height:175px;background:linear-gradient(125deg,#570018 0%,#800020 55%,#A63D55 100%);border-radius:18px;margin-bottom:0;position:relative;box-shadow:0 10px 26px rgba(128,0,32,.18)}
.profile-header-card{background:var(--surface);border:1px solid var(--border);border-radius:18px;padding:0 28px 24px;margin-bottom:24px;box-shadow:0 6px 22px rgba(128,0,32,.045)}
.profile-avatar-row{display:flex;align-items:flex-end;justify-content:space-between;gap:20px;flex-wrap:wrap;margin-bottom:18px}
.profile-avatar-wrap{position:relative;margin-top:-65px}
.profile-avatar-img{width:130px;height:130px;border-radius:50%;border:5px solid #fff;object-fit:cover;background:#bbb;display:block;box-shadow:0 6px 18px rgba(128,0,32,.16)}
.avatar-camera-btn{position:absolute;bottom:4px;right:4px;width:34px;height:34px;border-radius:50%;background:var(--primary);color:#fff;border:2px solid #fff;display:grid;place-items:center;font-size:14px;transition:.2s;text-decoration:none}
.avatar-camera-btn:hover{background:var(--primary-dark)}
.btn-edit-profile{display:inline-flex;align-items:center;gap:8px;padding:11px 24px;border:1.5px solid var(--primary);border-radius:10px;color:var(--primary);font-weight:700;font-size:14px;background:var(--surface);transition:.2s;text-decoration:none}
.btn-edit-profile:hover{background:var(--primary);color:#fff}
.profile-name-row{display:flex;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:6px}
.profile-name-row h2{margin:0;font-size:28px;font-weight:800;letter-spacing:-.8px}
.role-badge{background:var(--soft);color:var(--primary);border:1px solid #f4cad4;font-size:12px;font-weight:700;padding:5px 14px;border-radius:12px}
.profile-meta-line{margin:0;font-size:14px;color:var(--text);font-weight:600}
.profile-stats-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:16px;margin-bottom:26px}
.profile-stat-card{background:var(--surface);border:1px solid var(--border);border-radius:14px;padding:20px;text-align:center;text-decoration:none;color:inherit;transition:.2s;display:flex;flex-direction:column;align-items:center;justify-content:center;box-shadow:0 4px 16px rgba(143,11,39,.035)}
.profile-stat-card:hover{border-color:var(--primary);transform:translateY(-2px);box-shadow:0 10px 24px rgba(143,11,39,.10)}
.profile-stat-card strong{font-size:28px;font-weight:800;line-height:1.2;color:var(--primary)}
.profile-stat-card small{font-size:13px;color:var(--muted);font-weight:600;margin-top:4px}
.profile-tabs{display:flex;gap:28px;margin-bottom:18px;border-bottom:2px solid var(--border)}
.profile-tab{border:0;background:transparent;padding:12px 6px;font-size:15px;font-weight:700;color:var(--muted);cursor:pointer;position:relative;transition:.2s}
.profile-tab:hover,.profile-tab.active{color:var(--text)}
.profile-tab.active::after{content:'';position:absolute;bottom:-2px;left:0;right:0;height:3px;background:var(--primary);border-radius:3px 3px 0 0}
.profile-panel{background:var(--surface);border:1px solid var(--border);border-radius:16px;padding:28px}
.profile-panel h3{margin:0 0 12px;font-size:18px;font-weight:800}
.profile-panel .bio-text{margin:0 0 24px;font-size:14px;line-height:1.7;color:var(--muted)}
.profile-info-grid{display:grid;grid-template-columns:180px 1fr;gap:16px 20px;align-items:center;font-size:14px}
.profile-info-label{display:flex;align-items:center;gap:10px;color:var(--text);font-weight:600}
.profile-info-label i{font-size:18px;color:var(--muted)}
.profile-info-value{color:var(--muted);font-weight:500}
.back-pill{display:inline-flex;align-items:center;gap:8px;padding:9px 18px;border:1px solid var(--primary);border-radius:8px;color:var(--primary);font-weight:700;font-size:13px;text-decoration:none;transition:.2s;background:var(--surface);margin-bottom:18px}
.back-pill:hover{background:var(--primary);color:#fff}
.edit-profile-card{background:var(--surface);border:1px solid var(--border);border-radius:18px;padding:32px;max-width:920px}
.avatar-center-wrap{display:flex;flex-direction:column;align-items:center;gap:10px;margin-bottom:32px}
.avatar-photo-box{position:relative;width:110px;height:110px}
.avatar-photo-box img{width:100%;height:100%;border-radius:50%;object-fit:cover;border:3px solid var(--border)}
.avatar-edit-icon{position:absolute;bottom:2px;right:2px;width:30px;height:30px;border-radius:50%;background:#1e2028;color:#fff;display:grid;place-items:center;font-size:13px;border:2px solid #fff;cursor:pointer}
.form-grid-2{display:grid;grid-template-columns:1fr 1fr;gap:20px 28px}
.form-group{display:flex;flex-direction:column;gap:8px}
.form-group label{font-size:13px;font-weight:700;color:var(--text)}
.form-group input,.form-group select,.form-group textarea{border:1px solid #d0d0d5;border-radius:10px;padding:12px 16px;font-size:14px;outline-color:var(--primary);background:var(--surface);color:var(--text);font-family:inherit}
.form-group.full-width{grid-column:1/-1}
.edit-actions{display:flex;justify-content:flex-end;gap:14px;margin-top:28px}

/* Dark Theme */
body.dark{--bg:#15151a;--surface:#1e1e25;--text:#f6f4f6;--muted:#b1b1ba;--border:#34343d;--soft:#392029}
body.dark .header-search,body.dark .filter,body.dark .club-card-image,body.dark .club-card-image .flag-placeholder{background:#26262f;border-color:#3a3a45}
body.dark .filter.active{background:var(--primary);border-color:var(--primary);color:#fff}
body.dark .club-card{border-color:#34343d}
body.dark .club-card .category,body.dark .club-card .desc,body.dark .club-card .members{color:#b1b1ba}
body.dark .save-club-btn{background:#292933;color:#ddd;border-color:#444}
body.dark .tag{background:#2d2d37;color:#ccc}

/* Mobile Bottom Navigation */
.mobile-bottom-nav{display:none}
@media(max-width:1100px){:root{--sidebar:220px}.club-grid{grid-template-columns:repeat(2,minmax(0,1fr))}.registration-layout{grid-template-columns:minmax(0,1fr) 290px;gap:25px}.profile-stats-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media(max-width:850px){:root{--sidebar:0px;--header:72px}.topbar{grid-template-columns:auto 1fr auto;padding:0 14px;gap:10px}.brand img{width:140px;height:42px}.header-search{display:none}.user-info{display:none}.mobile-toggle{display:grid}.sidebar{width:255px;transform:translateX(-105%);transition:transform .25s;box-shadow:0 10px 30px rgba(0,0,0,.15)}.sidebar.open{transform:translateX(0)}.sidebar-backdrop.open{display:block;position:fixed;inset:var(--header) 0 0;z-index:30;background:rgba(0,0,0,.35)}.main{margin-left:0;padding:22px 14px 92px}.page-title{font-size:24px}.club-grid{grid-template-columns:repeat(2,minmax(0,1fr));gap:14px}.detail-columns,.registration-layout{grid-template-columns:1fr}.club-summary{order:-1}.form-grid-2{grid-template-columns:1fr}.profile-info-grid{grid-template-columns:1fr;gap:6px}.profile-info-value{margin-bottom:12px}.mobile-bottom-nav{display:grid;grid-template-columns:repeat(5,1fr);position:fixed;bottom:0;left:0;right:0;z-index:60;height:66px;background:rgba(255,255,255,.97);backdrop-filter:blur(10px);border-top:1px solid var(--border);box-shadow:0 -4px 20px rgba(128,0,32,.07)}.mbn-link{display:flex;flex-direction:column;align-items:center;justify-content:center;gap:3px;font-size:10.5px;font-weight:700;color:var(--muted);transition:.15s;padding:6px 2px}.mbn-link i{font-size:19px}.mbn-link.active{color:var(--primary)}body.dark .mobile-bottom-nav{background:rgba(30,30,37,.97);border-top-color:#34343d}}
@media(max-width:560px){.club-grid{grid-template-columns:1fr}.filters{gap:8px}.filter{padding:7px 14px;font-size:12px}.gallery{grid-template-columns:1fr 1fr;grid-template-rows:175px 96px 96px}.gallery-main{grid-column:1/-1;grid-row:1}.detail-top{flex-wrap:wrap}.club-logo{width:84px;height:84px}.detail-actions-wrap{width:100%;margin-left:0}.detail-action{flex:1;justify-content:center}.detail-tabs{gap:4px;overflow-x:auto}.detail-tabs a{padding:10px 14px;font-size:13px}.form-grid{grid-template-columns:1fr}.field.full{grid-column:auto;margin-top:5px}.form-actions{flex-direction:column-reverse}.form-actions button,.form-actions a{width:100%}.profile-stats-grid{grid-template-columns:repeat(2,minmax(0,1fr));gap:10px}.profile-stat-card{padding:14px 10px}.profile-header-card{padding:0 16px 18px}.profile-avatar-img{width:96px;height:96px}.profile-avatar-wrap{margin-top:-48px}.profile-avatar-row{flex-direction:column;align-items:flex-start}.btn-edit-profile{width:100%;justify-content:center}.edit-profile-card,.profile-panel,.notif-item{padding:18px 14px}.notif-item{gap:12px}.notif-icon-circle{width:40px;height:40px;font-size:18px}}
</style>
