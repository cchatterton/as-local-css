/* global acorn, aslcJsQuality */
(function () {
	'use strict';

	const field = document.querySelector('[name="aslc_js_findings"]');
	if (!field) {
		return;
	}

	function documentMember(node, name) {
		return node && node.type === 'MemberExpression' && !node.computed &&
			node.object.name === 'document' && node.property.name === name;
	}

	function readinessFinding(node) {
		const pending = [node];
		let listener = null;
		while (pending.length) {
			const current = pending.pop();
			if (documentMember(current, 'readyState')) {
				return null;
			}
			if (current.type === 'CallExpression' && documentMember(current.callee, 'addEventListener') &&
				current.arguments[0]?.value === 'DOMContentLoaded') {
				listener = current;
			}
			for (const value of Object.values(current)) {
				if (Array.isArray(value)) {
					pending.push(...value.filter(child => child && child.type));
				} else if (value && typeof value === 'object' && value.type) {
					pending.push(value);
				}
			}
		}
		return listener;
	}

	function scan(record) {
		const findings = [];
		const add = (rule, node) => findings.push({ id: record.id, rule, line: node.loc.start.line });
		let program;
		try {
			program = acorn.parse(record.source, { ecmaVersion: 'latest', locations: true });
		} catch (error) {
			if (error.name !== 'SyntaxError' || !error.loc) {
				throw error;
			}
			return [{ id: record.id, rule: 'syntax', line: error.loc.line, detail: error.message }];
		}

		const body = program.body.filter(node => !node.directive && node.type !== 'EmptyStatement');
		const first = body[0];
		if (!first) {
			return findings;
		}
		const declaration = body.find(node => ['VariableDeclaration', 'FunctionDeclaration', 'ClassDeclaration'].includes(node.type));
		const call = first.expression;
		const wrapper = body.length === 1 && call?.type === 'CallExpression' ? call.callee.type : '';
		if (declaration) {
			add('global', declaration);
		} else if (wrapper === 'FunctionExpression') {
			add('legacy_wrapper', first);
		} else if (wrapper !== 'ArrowFunctionExpression') {
			add('wrapper', first);
		}
		if (record.timing !== 'normal') {
			const listener = readinessFinding(program);
			if (listener) {
				add('dom_ready', listener);
			}
		}
		return findings;
	}

	field.form.addEventListener('submit', event => {
		try {
			field.value = JSON.stringify(aslcJsQuality.records.flatMap(scan));
		} catch (error) {
			event.preventDefault();
			window.alert(aslcJsQuality.failure);
		}
	});
}());
