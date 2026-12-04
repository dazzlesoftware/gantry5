# Pulse test fixtures (sourced by joomla.sh when GENESIS_E2E_THEME=pulse; TEST ONLY).
#
# One template style per Pulse layout preset (the style's "preset" parameter selects the layout; no
# outline folder is needed) and a "Pulse Demo" menu whose items use them: the static demonstration
# pages and real Joomla pages (login, registration, password reset, Smart Search, category blog,
# category list, contact) under the matching Pulse layouts. Uses API(), SQL(), CLI(), log(),
# $style_id and $a1 from joomla.sh.

pulse_style() { # preset title -> style id
  SQL "INSERT INTO #__template_styles (template, client_id, home, title, inheritable, parent, params) SELECT template, client_id, '0', 'Pulse - $2', inheritable, parent, '{\"preset\":\"$1\"}' FROM #__template_styles WHERE id=${style_id}"
  SQL "SELECT MAX(id) FROM #__template_styles WHERE title='Pulse - $2'" --scalar
}

API -X POST http://localhost/api/index.php/v1/menus/site --data '{"menutype":"pulse-demo","title":"Pulse Demo","description":"Pulse E2E pages"}' >/dev/null

pulse_item() { # title expectedAlias link componentElement styleId [requestJson]
  local cid alias req="${6:-}"
  [[ -n $req ]] || req='{}'
  cid=$(SQL "SELECT extension_id FROM #__extensions WHERE type='component' AND element='$4'" --scalar)
  alias=$(API -X POST http://localhost/api/index.php/v1/menus/site/items --data @- <<JSON | php -r '$j=json_decode(stream_get_contents(STDIN), true); echo $j["data"]["attributes"]["alias"] ?? "";'
{"title":"$1","menutype":"pulse-demo","type":"component","component_id":${cid},
 "link":"$3","request":${req},
 "parent_id":1,"published":1,"language":"*","access":1,"browserNav":0}
JSON
)
  [[ "$alias" == "$2" ]] || { log "pulse menu item '$1': alias '$alias', expected '$2'"; exit 1; }
  SQL "UPDATE #__menu SET template_style_id=$5 WHERE menutype='pulse-demo' AND alias='$2' AND client_id=0"
}

article_link="index.php?option=com_content&view=article&id=${a1}"
article_req="{\"id\":\"${a1}\"}"
for preset in home demo_home demo_browse demo_watch demo_channel demo_dashboard demo_states demo_components left_sidebar right_sidebar both_sidebars centered full_width dashboard focused; do
  title=$(echo "$preset" | tr '_' ' ')
  sid=$(pulse_style "$preset" "$title")
  alias=$(echo "$preset" | tr '_' '-')
  pulse_item "Pulse $title" "pulse-${alias}" "$article_link" com_content "$sid" "$article_req"
done

auth=$(pulse_style authentication 'authentication')
pulse_item 'Pulse Login' 'pulse-login' 'index.php?option=com_users&view=login' com_users "$auth"
pulse_item 'Pulse Register' 'pulse-register' 'index.php?option=com_users&view=registration' com_users "$auth"
pulse_item 'Pulse Reset' 'pulse-reset' 'index.php?option=com_users&view=reset' com_users "$auth"
pulse_item 'Pulse Search' 'pulse-search' 'index.php?option=com_finder&view=search' com_finder "$style_id"
pulse_item 'Pulse Blog' 'pulse-blog' 'index.php?option=com_content&view=category&layout=blog&id=2' com_content "$style_id" '{"id":"2"}'
pulse_item 'Pulse List' 'pulse-list' 'index.php?option=com_content&view=category&id=2' com_content "$style_id" '{"id":"2"}'

# A module in the right sidebar position (empty positions are dropped, so the right-sidebar layouts need content).
SQL "INSERT INTO #__modules (title, note, content, ordering, position, published, module, access, showtitle, params, client_id, language) VALUES ('Pulse Right Sidebar', '', '<p>Right sidebar module (E2E fixture).</p>', 1, 'sidebar', 1, 'mod_custom', 1, 1, '{\"prepare_content\":\"0\",\"layout\":\"_:default\",\"moduleclass_sfx\":\"\",\"cache\":\"0\",\"module_tag\":\"div\",\"bootstrap_size\":\"0\",\"header_tag\":\"h3\",\"header_class\":\"\",\"style\":\"0\"}', 0, '*')"
SQL "INSERT INTO #__modules_menu (moduleid, menuid) SELECT MAX(id), 0 FROM #__modules WHERE title='Pulse Right Sidebar'"

# Registration on (the account particle shows "Sign up" only when it is allowed), and the Smart Search index.
SQL "UPDATE #__extensions SET params=JSON_SET(params, '\$.allowUserRegistration', '1') WHERE type='component' AND element='com_users'"
CLI finder:index >/dev/null || log "finder:index failed (Smart Search results will be empty)"
log "pulse: $(SQL "SELECT COUNT(*) FROM #__menu WHERE menutype='pulse-demo'" --scalar) demo menu items, $(SQL "SELECT COUNT(*) FROM #__template_styles WHERE title LIKE 'Pulse - %'" --scalar) styles"
