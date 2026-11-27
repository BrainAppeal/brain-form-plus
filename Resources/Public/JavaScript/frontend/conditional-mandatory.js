/**
 * Conditional mandatory fields of EXT:brain_form_plus.
 *
 * Reads the rules from form[data-conditional-mandatory] (written by ConditionalMandatoryListener,
 * rule logic see ConditionalMandatoryRule) and switches the affected mandatory elements between
 * mandatory and optional whenever the choice element changes:
 *
 * - "required" / "aria-required" attributes of the form controls,
 * - data-conditional-required="1|0" on the form controls, for scripts that are initialized later,
 * - the required mark (hidden attribute),
 * - event "ba-toggle-mandatory-field" (detail.isRequired) on every form control, the same event
 *   as EXT:brain_powermail dispatches, so custom client side validations can follow.
 */
(function () {
    'use strict';

    var DEFAULT_KEY = '__default';
    var EMPTY_KEY = '0';
    var EVENT_NAME = 'ba-toggle-mandatory-field';

    /**
     * Form controls of an element: names end with "[identifier]" or "[identifier][]".
     */
    function getControls(form, identifier) {
        var single = '[' + identifier + ']';
        var multiple = single + '[]';
        return Array.prototype.filter.call(form.elements, function (control) {
            var name = control.name || '';
            return control.type !== 'hidden'
                && (name.slice(-single.length) === single || name.slice(-multiple.length) === multiple);
        });
    }

    function getValues(controls) {
        var values = [];
        controls.forEach(function (control) {
            if (control.type === 'checkbox' || control.type === 'radio') {
                if (control.checked && control.value !== '') {
                    values.push(control.value);
                }
            } else if (control.tagName === 'SELECT') {
                Array.prototype.forEach.call(control.selectedOptions, function (option) {
                    if (option.value !== '') {
                        values.push(option.value);
                    }
                });
            } else if (control.value !== '') {
                values.push(control.value);
            }
        });
        return values.length ? values : [EMPTY_KEY];
    }

    function getMandatoryFields(rule, values) {
        var map = rule.map || {};
        var mandatory = [];
        values.forEach(function (value) {
            var fields = Object.prototype.hasOwnProperty.call(map, value) ? map[value] : map[DEFAULT_KEY];
            (fields || []).forEach(function (field) {
                if (mandatory.indexOf(field) === -1) {
                    mandatory.push(field);
                }
            });
        });
        return mandatory;
    }

    function getRequiredMarks(form, control, configuration) {
        var selector = configuration.requiredMarkSelector;
        if (!selector) {
            return [];
        }
        var containers = [];
        var wrapper = configuration.wrapperSelector ? control.closest(configuration.wrapperSelector) : null;
        if (wrapper) {
            containers.push(wrapper);
        } else {
            if (control.id) {
                Array.prototype.forEach.call(form.querySelectorAll('label[for="' + control.id + '"]'), function (label) {
                    containers.push(label);
                });
            }
            var fieldset = control.type === 'checkbox' || control.type === 'radio' ? control.closest('fieldset') : null;
            var legend = fieldset ? fieldset.querySelector('legend') : null;
            if (legend) {
                containers.push(legend);
            }
        }
        var marks = [];
        containers.forEach(function (container) {
            Array.prototype.forEach.call(container.querySelectorAll(selector), function (mark) {
                marks.push(mark);
            });
        });
        return marks;
    }

    function setRequired(form, control, isRequired, configuration) {
        control.dataset.conditionalRequired = isRequired ? '1' : '0';
        if (isRequired) {
            control.setAttribute('required', 'required');
            control.setAttribute('aria-required', 'true');
        } else {
            control.removeAttribute('required');
            control.setAttribute('aria-required', 'false');
        }
        getRequiredMarks(form, control, configuration).forEach(function (mark) {
            mark.hidden = !isRequired;
        });
        control.dispatchEvent(new CustomEvent(EVENT_NAME, {bubbles: true, detail: {isRequired: isRequired}}));
    }

    function initializeRule(form, rule, configuration) {
        var choiceControls = getControls(form, rule.field);
        if (!choiceControls.length) {
            return;
        }
        var apply = function () {
            var mandatoryFields = getMandatoryFields(rule, getValues(choiceControls));
            (rule.affectedFields || []).forEach(function (identifier) {
                var isRequired = mandatoryFields.indexOf(identifier) !== -1;
                getControls(form, identifier).forEach(function (control) {
                    setRequired(form, control, isRequired, configuration);
                });
            });
        };
        choiceControls.forEach(function (control) {
            control.addEventListener('change', apply);
        });
        apply();
    }

    function initialize() {
        Array.prototype.forEach.call(document.querySelectorAll('form[data-conditional-mandatory]'), function (form) {
            if (form.dataset.conditionalMandatoryInitialized) {
                return;
            }
            form.dataset.conditionalMandatoryInitialized = '1';
            var configuration;
            try {
                configuration = JSON.parse(form.dataset.conditionalMandatory);
            } catch (e) {
                return;
            }
            (configuration.rules || []).forEach(function (rule) {
                initializeRule(form, rule, configuration);
            });
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initialize);
    } else {
        initialize();
    }
})();
