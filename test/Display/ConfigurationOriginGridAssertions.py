# Shared regression assertions for the configuration-origin presentation in real grids.
from playwright.sync_api import expect
import re

ORIGIN_KEYS = ['configuration_origin', 'configuration_all_origins', 'configuration_fixed', 'configuration_custom', 'configuration_fixed_editable', 'configuration_fixed_readonly']


def check_origin_grid(page, root, flag, id_key, sub_selector, fixed, editable, custom_count, text, requests):
	rows = root.locator('tbody tr.mg-row')
	selector = root.locator('[data-filter-key="' + flag + '"] select')
	expect(selector).to_have_accessible_name(text['configuration_origin'])
	assert selector.locator('option').all_text_contents() == [text['configuration_all_origins'], text['configuration_fixed'], text['configuration_custom']]
	selector.select_option('1')
	expect(rows).to_have_count(len(fixed))
	for identifier in fixed:
		label = text['configuration_fixed_editable' if identifier in editable else 'configuration_fixed_readonly']
		sub = root.locator(sub_selector).filter(has_text=re.compile(r'^' + re.escape(identifier + ' · ' + label)))
		expect(sub).to_have_count(1)
		assert sub.evaluate('(node) => [...node.childNodes].filter(n => n.nodeType === 3).map(n => n.textContent).join("").trim()') == identifier + ' · ' + label
		assert sub.evaluate('(node) => getComputedStyle(node).fontSize') == '12px'
		assert sub.evaluate('(node) => getComputedStyle(node).color') == 'rgb(102, 102, 102)'
		assert sub.evaluate('(node, labels) => [...node.closest("tr").querySelectorAll(".mg-pill")].every(p => !labels.includes(p.textContent.trim()))', [text['configuration_fixed_editable'], text['configuration_fixed_readonly'], text['configuration_fixed'], text['configuration_custom'], 'built-in', 'custom'])
	assert any(p.get('filters', {}).get(flag) == '1' for p in requests)
	selector.select_option('0')
	if custom_count:
		expect(rows.first).to_be_visible()
		expect(root.locator(sub_selector).filter(has_text=re.compile(re.escape(text['configuration_fixed_editable']) + '|' + re.escape(text['configuration_fixed_readonly'])))).to_have_count(0)
	else:
		expect(rows).to_have_count(0)
	assert any(p.get('filters', {}).get(flag) == '0' for p in requests)
	selector.select_option('')
	expect(rows.first).to_be_visible()
	trigger = root.locator('[data-mg-focus-key="column-menu-' + id_key + '"]')
	def sort(key, direction):
		trigger.click()
		action = page.locator('[data-mg-header-menu-action="sort-' + key + '-' + direction + '"]:visible')
		expect(action).to_be_visible()
		if key == flag:
			expect(action).to_contain_text(text['configuration_origin'])
		before = len(requests)
		action.click()
		for _ in range(100):
			if any(p.get('sort', [{}])[0].get('key') == key and p['sort'][0].get('dir') == direction for p in requests[before:] if p.get('mode') == 'page'):
				break
			page.wait_for_timeout(30)
		else:
			raise AssertionError(('Missing sort request', key, direction, requests[before:]))
		expect(rows.first).to_be_visible()
	sort(flag, 'desc')
	expect(rows.first.locator(sub_selector).first).to_contain_text(text['configuration_fixed_editable'] if fixed == editable else re.compile(re.escape(text['configuration_fixed_editable']) + '|' + re.escape(text['configuration_fixed_readonly'])))
	sort(flag, 'asc')
	if custom_count:
		expect(rows.first.locator(sub_selector).first).not_to_contain_text(re.compile(re.escape(text['configuration_fixed_editable']) + '|' + re.escape(text['configuration_fixed_readonly'])))
	sort(id_key, 'asc')


STATUS_KEYS = ['status', 'all_states', 'enabled', 'disabled']


def check_enabled_pages(fetch, id_key, origin_key):
	# Check the authoritative list before slicing, including both values and combined filters.
	initial = fetch({'mode': 'page', 'pageSize': 250})
	assert initial['ok'] and initial['total'] == len(initial['data'])
	rows = initial['data']
	assert {row['enabled'] for row in rows} == {True, False}
	assert all(type(row['enabled']) is bool for row in rows)
	for direction in ['asc', 'desc']:
		expected = sorted(rows, key=lambda row: (row['enabled'], row[id_key].lower()), reverse=direction == 'desc')
		actual = []
		for page in range(1, len(rows) + 1):
			result = fetch({'mode': 'page', 'pageSize': 1, 'page': page, 'sort': [{'key': 'enabled', 'dir': direction}]})
			assert result['ok'] and result['total'] == len(rows)
			assert result['appliedSort'][0]['key'] == 'enabled' and result['appliedSort'][0]['dir'] == direction
			actual.extend(row[id_key] for row in result['data'])
		assert actual == [row[id_key] for row in expected]
	for origin in ['', '0', '1']:
		for status in ['', '0', '1']:
			expected = {row[id_key] for row in rows if (not origin or row[origin_key] is (origin == '1')) and (not status or row['enabled'] is (status == '1'))}
			result = fetch({'mode': 'page', 'filters': {origin_key: origin, 'enabled': status}})
			assert result['ok'] and result['total'] == len(expected)
			assert {row[id_key] for row in result['data']} == expected


def check_status_grid(page, root, flag, id_key, enabled_count, disabled_count, text, requests):
	rows = root.locator('tbody tr.mg-row')
	status_cells = rows.locator('td[data-mg-column-key="enabled"]')
	header = root.locator('thead th[data-mg-column-key="enabled"]')
	expect(header).to_be_visible()
	expect(header).to_contain_text(text['status'])
	assert header.evaluate('(node) => node.previousElementSibling.dataset.mgColumnKey') == id_key
	assert header.evaluate('(node) => node.style.width') == '155px'
	# The shared min-width: 100% table may distribute surplus width.
	assert header.evaluate('(node) => node.getBoundingClientRect().width') >= 155
	selector = root.locator('[data-filter-key="enabled"] select')
	expect(selector).to_have_accessible_name(text['status'])
	assert selector.locator('option').all_text_contents() == [text['all_states'], text['enabled'], text['disabled']]
	assert selector.locator('option').evaluate_all('(nodes) => nodes.map(n => n.value)') == ['', '1', '0']
	assert selector.evaluate('(node) => node.closest(".mg-filter-group").previousElementSibling.dataset.filterKey') == flag

	def await_request(start, predicate):
		for _ in range(100):
			if any(predicate(p) for p in requests[start:] if p.get('mode') == 'page'):
				return
			page.wait_for_timeout(30)
		raise AssertionError(('Missing status request', requests[start:]))

	def verify_rows():
		# Every row has one shared status pill in its own cell, not in another column.
		assert rows.evaluate_all('''(nodes, labels) => nodes.every(row => {
			const cell = row.querySelector('td[data-mg-column-key="enabled"]');
			const pills = [...row.querySelectorAll('.mg-pill')].filter(p => labels.includes(p.textContent.trim()));
			return cell && pills.length === 1 && cell.contains(pills[0]) &&
				pills[0].classList.contains(pills[0].textContent.trim() === labels[0] ? 'mg-pill-success' : 'mg-pill-neutral');
		})''', [text['enabled'], text['disabled']])

	verify_rows()
	for value, count, tone, opposite in [('0', disabled_count, 'neutral', 'success'), ('1', enabled_count, 'success', 'neutral')]:
		start = len(requests)
		selector.select_option(value)
		await_request(start, lambda p: p.get('filters', {}).get('enabled') == value)
		if count:
			expect(status_cells.locator('.mg-pill-' + tone).first).to_be_visible()
			expect(status_cells.locator('.mg-pill-' + opposite)).to_have_count(0)
		else:
			expect(rows).to_have_count(0)
		verify_rows()
	selector.select_option('')
	expect(rows.first).to_be_visible()

	trigger = root.locator('[data-mg-focus-key="column-menu-enabled"]')
	def sort(key, direction):
		menu = trigger if key == 'enabled' else root.locator('[data-mg-focus-key="column-menu-' + id_key + '"]')
		menu.click()
		action = page.locator('[data-mg-header-menu-action="sort-' + key + '-' + direction + '"]:visible')
		expect(action).to_be_visible()
		if key == 'enabled':
			expect(action).to_contain_text(text['status'])
		start = len(requests)
		action.click()
		await_request(start, lambda p: p.get('sort', [{}])[0].get('key') == key and p['sort'][0].get('dir') == direction)
		expect(rows.first).to_be_visible()
	sort('enabled', 'asc')
	expect(status_cells.first.locator('.mg-pill-' + ('neutral' if disabled_count else 'success'))).to_be_visible()
	sort('enabled', 'desc')
	expect(status_cells.first.locator('.mg-pill-' + ('success' if enabled_count else 'neutral'))).to_be_visible()
	verify_rows()
	sort(id_key, 'asc')


def check_toolbar(page, root, module_url, reload_label, identity_key=None, identity_icon=None, create_label=None):
	toolbar = root.locator('.mg-zone').first
	reload = toolbar.get_by_role('button', name=reload_label, exact=True)
	expect(reload).to_be_visible()
	expect(root.get_by_role('button', name=reload_label, exact=True)).to_have_count(1)
	def icon(button_or_label, name):
		expected = page.evaluate('''async ([url, name]) => (await import(url)).createIcon(name).outerHTML''', [module_url, name])
		svg = button_or_label.locator('svg.mg-icon')
		expect(svg).to_have_count(1)
		assert svg.evaluate('(node) => node.outerHTML') == expected
		expect(svg).to_have_attribute('aria-hidden', 'true')
	assert reload.evaluate('(node) => node.parentElement.classList.contains("mg-inline-buttons") && node.classList.contains("mg-button") && node.classList.contains("mg-icon-button") && node.type === "button"')
	icon(reload, 'arrow-clockwise')
	if create_label:
		create = toolbar.get_by_role('button', name=create_label, exact=True)
		expect(create).to_be_visible()
		assert create.evaluate('(node) => getComputedStyle(node).backgroundColor') == 'rgb(47, 93, 145)'
		assert create.evaluate('(node) => getComputedStyle(node).color') == 'rgb(255, 255, 255)'
		assert create.evaluate('(node) => node.nextElementSibling.textContent.trim()') == reload_label
		icon(create, 'plus-lg')
	if identity_key:
		cells = root.locator('tbody tr.mg-row td[data-mg-column-key="' + identity_key + '"]')
		expect(cells.first).to_be_visible()
		expected = page.evaluate('async ([url, name]) => (await import(url)).createIcon(name).outerHTML', [module_url, identity_icon])
		assert cells.evaluate_all('''(nodes, expected) => nodes.every(node => {
			const label = node.querySelector('.mg-cell-label');
			const icons = label?.querySelectorAll('svg.mg-icon');
			return icons?.length === 1 && icons[0].outerHTML === expected && icons[0].getAttribute('aria-hidden') === 'true';
		})''', expected)
	return reload


# Verify the shared palette and natural flow of the two neighboring controls.
def check_control_palette(root, reload_label):
	root.page.mouse.move(0, 0)
	reload = root.locator('.mg-zone[data-zone="toolbar"]').get_by_role('button', name=reload_label, exact=True)
	expect(reload).to_be_visible()
	assert reload.evaluate('(node) => getComputedStyle(node).backgroundColor') == 'rgb(248, 249, 250)'
	search = root.locator('input[type="search"].mg-input')
	expect(search).to_be_visible()
	assert search.evaluate('(node) => getComputedStyle(node).backgroundColor') == 'rgb(255, 255, 255)'
	selects = root.locator('.mg-zone select.mg-select:visible')
	expect(selects.first).to_be_visible()
	assert selects.evaluate_all('(nodes) => nodes.every(node => getComputedStyle(node).backgroundColor === "rgb(248, 249, 250)")')
	assert selects.evaluate_all('''nodes => nodes.every(node => [...node.querySelectorAll('option, optgroup')].every(option => getComputedStyle(option).backgroundColor === 'rgb(255, 255, 255)' && getComputedStyle(option).color === 'rgb(34, 34, 34)'))''')
	reload.hover()
	assert reload.evaluate('(node) => getComputedStyle(node).backgroundColor') == 'rgb(241, 243, 245)'
	select = selects.first
	select.hover()
	assert select.evaluate('(node) => getComputedStyle(node).backgroundColor') == 'rgb(241, 243, 245)'
	value = select.input_value()
	select.press('Space')
	# A native popup may be painted by the OS, outside the document. Its option
	# style must stay light, and Escape must not change the selected value.
	assert select.locator('option').evaluate_all('(nodes) => nodes.every(node => getComputedStyle(node).backgroundColor === "rgb(255, 255, 255)")')
	select.press('Escape')
	assert select.input_value() == value
	root.page.mouse.move(0, 0)
	assert select.evaluate('(node) => getComputedStyle(node).backgroundColor') == 'rgb(248, 249, 250)'
	check_vertical_grid_spacing(root)


def check_vertical_grid_spacing(root):
	assert root.locator('.mg-layout-root').evaluate('''node => {
		const children = [...node.children].filter(child => child.getBoundingClientRect().height > 0);
		return getComputedStyle(node).rowGap === '10px' &&
			[...node.querySelectorAll('.mg-zone')].every(zone => getComputedStyle(zone).columnGap === '8px') &&
			children.slice(1).every((child, i) => Math.abs(child.getBoundingClientRect().top - children[i].getBoundingClientRect().bottom - 10) < 1);
	}''')


def check_export_popup_alignment(trigger, menu):
	expect(menu).to_be_visible()
	# The shared dropdown positions on an animation frame after opening.
	trigger.page.wait_for_function('''({node, trigger}) => {
		const a = trigger.getBoundingClientRect(), b = node.getBoundingClientRect();
		const margin = 8, gap = 4;
		const start = innerWidth - margin - a.left;
		const end = a.right - margin;
		const align = b.width > start && end > start ? 'end' : 'start';
		const x = align === 'start' ? a.left : a.right - b.width;
		const expected = Math.max(margin, Math.min(x, innerWidth - margin - b.width));
		const availableBelow = innerHeight - margin - a.bottom - gap;
		const availableAbove = a.top - margin - gap;
		const naturalHeight = node.scrollHeight + node.offsetHeight - node.clientHeight;
		const upward = naturalHeight > availableBelow && availableAbove > availableBelow;
		return node.dataset.mgDropdownAlign === align && Math.abs(b.left - expected) < 2 &&
			b.left >= margin - 1 && b.right <= innerWidth - margin + 1 &&
			(upward ? Math.abs(b.bottom - (a.top - gap)) < 2 : Math.abs(b.top - (a.bottom + gap)) < 2);
	}''', arg={'node': menu.element_handle(), 'trigger': trigger.element_handle()}, timeout=5000)


def check_selection_export_flow(root):
	frame = root.locator('.mg-bulk-actions')
	expect(frame).to_be_visible()
	assert frame.evaluate('''node => {
		const next = node.nextElementSibling;
		if (!next?.matches('.mg-export-dropdown')) return false;
		if (getComputedStyle(next).marginInlineStart !== '0px') return false;
		if (getComputedStyle(node).backgroundColor !== 'rgb(248, 249, 250)') return false;
		const a = node.getBoundingClientRect(), b = next.getBoundingClientRect();
		const zone = node.parentElement;
		const rtl = getComputedStyle(zone).direction === 'rtl';
		const gap = parseFloat(getComputedStyle(zone).columnGap);
		if (Math.min(a.bottom, b.bottom) > Math.max(a.top, b.top)) {
			return Math.abs((rtl ? a.left - b.right : b.left - a.right) - gap) < 1;
		}
		return Math.abs(rtl ? b.right - zone.getBoundingClientRect().right : b.left - zone.getBoundingClientRect().left) < 1;
	}''')
