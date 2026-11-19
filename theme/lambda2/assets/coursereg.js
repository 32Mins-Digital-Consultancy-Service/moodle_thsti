/**
 * BRIC-THSTI course registration form (course/registration.php): splits the form into sections that open
 * one after another. Without this script the page is one long form; the server checks everything either way.
 */
(function() {
    var root = document.getElementById('courseReg');
    var form = root && root.querySelector('form.mform');
    if (!form) {
        return;
    }

    var STEPS = [
        {title: 'Course details', intro: 'The course you are registering for.', items: ['courseinfo']},
        {title: 'Personal information', intro: 'Enter your name exactly as it should appear on your certificate.',
            items: ['firstname', 'lastname', 'thstidob', 'thstigendergrp', 'email', 'phone2', 'city', 'thstistate', 'country', 'address']},
        {title: 'Educational & professional background', intro: '',
            items: ['thstiqualification', 'thstibackgroundgrp', 'thstilicense', 'thstilicensehelp', 'thstioccupationgrp',
                'institution', 'thstidesignation', 'thstipriorgrp', 'thstireasons', 'thstireasonsother']},
        {title: 'How did you hear about this course?', intro: '', items: ['thstiheardgrp']},
        {title: 'Declaration & consent', intro: 'Please read the linked documents before you agree.',
            items: ['thsticonfirm', 'thstiagree', 'thstiprivacy', 'thstiemailupdates', 'thstisignature']}
    ];
    var HALF = ['firstname', 'lastname', 'thstidob', 'thstigendergrp', 'email', 'phone2', 'city', 'thstistate', 'country',
        'institution', 'thstidesignation'];
    var LICENSED = ['MBBS', 'BDS', 'BPharm', 'BUMS', 'BHMS', 'BAMS', 'BSc Nursing'];

    function item(name) {
        var it = document.getElementById('fitem_id_' + name) || document.getElementById('fgroup_id_' + name);
        if (!it) { // Checkboxes have no id on their row.
            var el = document.getElementById('id_' + name);
            it = el && el.closest('.fitem');
        }
        return it;
    }
    function field(name) {
        return form.elements[name];
    }
    function val(name) {
        var f = field(name);
        if (!f) {
            return '';
        }
        if (f.length !== undefined && !f.tagName) { // Radio list.
            for (var i = 0; i < f.length; i++) {
                if (f[i].checked) {
                    return f[i].value;
                }
            }
            return '';
        }
        if (f.type === 'checkbox') {
            return f.checked ? '1' : '';
        }
        return (f.value || '').trim();
    }

    // Build the sections.
    var buttons = item('buttonar');
    var steps = STEPS.map(function(def, i) {
        var box = document.createElement('div');
        box.className = 'ts-step';
        box.innerHTML = '<h2 class="ts-step-title">' + (i + 1) + '. ' + def.title + '</h2>'
            + (def.intro ? '<p class="ts-step-intro">' + def.intro + '</p>' : '');
        def.items.forEach(function(name) {
            var it = item(name);
            if (it) {
                if (HALF.indexOf(name) !== -1) {
                    it.classList.add('ts-half');
                }
                box.appendChild(it);
            }
        });
        return box;
    });
    var nav = document.createElement('div');
    nav.className = 'ts-nav';
    nav.innerHTML = '<button type="button" class="ts-btn" data-ts="back">Back</button>'
        + '<button type="button" class="ts-btn primary" data-ts="next">Save &amp; continue</button>';
    var holder = document.createElement('div');
    steps.forEach(function(s) {
        holder.appendChild(s);
    });
    holder.appendChild(nav);
    form.insertBefore(holder, form.firstChild);
    if (buttons) {
        nav.appendChild(buttons);
    }

    // Step indicator.
    var list = document.getElementById('tsSteps');
    list.classList.remove('cr-hidden');
    STEPS.forEach(function(def, i) {
        var li = document.createElement('li');
        li.innerHTML = '<button type="button">' + (i + 1) + '. ' + def.title + '</button>';
        li.firstChild.addEventListener('click', function() {
            if (li.classList.contains('is-done')) {
                show(i);
            }
        });
        list.appendChild(li);
    });

    var current = 0;
    var reached = 0;
    function show(i) {
        i = Math.max(0, Math.min(i, steps.length - 1));
        current = i;
        reached = Math.max(reached, i);
        steps.forEach(function(s, j) {
            s.classList.toggle('is-active', j === i);
            var li = list.children[j];
            li.classList.toggle('is-active', j === i);
            li.classList.toggle('is-done', j !== i && j <= reached);
        });
        nav.querySelector('[data-ts="back"]').hidden = i === 0;
        nav.querySelector('[data-ts="next"]').hidden = i === steps.length - 1;
        if (buttons) {
            buttons.classList.toggle('cr-hidden', i !== steps.length - 1);
        }
        root.scrollIntoView({behavior: 'smooth', block: 'start'});
    }

    // Client checks per section.
    function error(name, msg) {
        var it = item(name) || item(name + 'grp');
        if (!it) {
            return null;
        }
        var e = it.querySelector('.ts-err');
        if (!e) {
            e = document.createElement('div');
            e.className = 'ts-err';
            (it.querySelector('.felement') || it).appendChild(e);
        }
        e.textContent = msg || '';
        var f = field(name);
        if (f && f.classList) {
            f.classList.toggle('is-invalid', !!msg);
        }
        return msg ? it : null;
    }
    function check(i) {
        var bad = [];
        function need(name, ok, msg) {
            var it = error(name, ok ? '' : msg);
            if (it) {
                bad.push(it);
            }
        }
        if (i === 1) {
            need('firstname', val('firstname') !== '', 'Please enter your first name.');
            need('lastname', val('lastname') !== '', 'Please enter your last name.');
            var dob = val('thstidob');
            need('thstidob', dob !== '' && !isNaN(Date.parse(dob)) && new Date(dob) < new Date(),
                'Please enter a valid date of birth.');
            need('phone2', /^\+?[0-9][0-9 \-]{6,18}$/.test(val('phone2')), 'Please enter a valid mobile number.');
            need('city', val('city') !== '', 'Please enter your city.');
            need('thstistate', val('thstistate') !== '', 'Please enter your state.');
            need('country', val('country') !== '', 'Please select your country.');
        } else if (i === 2) {
            need('thstiqualification', val('thstiqualification') !== '', 'Please enter your highest qualification.');
            var bg = val('thstibackground');
            need('thstibackground', bg !== '', 'Please select your professional background.');
            need('thstilicense', LICENSED.indexOf(bg) === -1 || val('thstilicense') !== '',
                'Please enter your licence/registration number.');
        } else if (i === 4) {
            need('thsticonfirm', val('thsticonfirm') !== '', 'Please confirm this statement.');
            need('thstiagree', val('thstiagree') !== '', 'Please agree to the course terms and policies.');
            need('thstiprivacy', val('thstiprivacy') !== '', 'Please accept the privacy policy.');
            need('thstisignature', val('thstisignature') !== '', 'Please type your full name as your signature.');
        }
        if (bad.length) {
            var f = bad[0].querySelector('input:not([type=hidden]), select, textarea');
            if (f) {
                f.focus();
            }
        }
        return !bad.length;
    }

    nav.addEventListener('click', function(e) {
        var b = e.target.closest('[data-ts]');
        if (!b) {
            return;
        }
        if (b.dataset.ts === 'back') {
            show(current - 1);
        } else if (check(current)) {
            show(current + 1);
        }
    });
    form.addEventListener('submit', function(e) {
        if (e.submitter && e.submitter.id === 'id_cancel') {
            return;
        }
        for (var i = 0; i < steps.length; i++) {
            if (!check(i)) {
                e.preventDefault();
                show(i);
                return;
            }
        }
    });
    // Enter in a field moves to the next section instead of submitting early.
    form.addEventListener('keydown', function(e) {
        if (e.key === 'Enter' && e.target.tagName !== 'TEXTAREA' && current < steps.length - 1) {
            e.preventDefault();
            nav.querySelector('[data-ts="next"]').click();
        }
    });

    // Date of birth uses the browser's date picker.
    var dobf = field('thstidob');
    if (dobf) {
        var m = /^(\d{1,2})\/(\d{1,2})\/(\d{4})$/.exec(dobf.value);
        dobf.type = 'date';
        dobf.max = new Date().toISOString().slice(0, 10);
        if (m) {
            dobf.value = m[3] + '-' + ('0' + m[2]).slice(-2) + '-' + ('0' + m[1]).slice(-2);
        }
    }

    // Licence number only for the listed medical backgrounds.
    function licence() {
        var on = LICENSED.indexOf(val('thstibackground')) !== -1;
        ['thstilicense', 'thstilicensehelp'].forEach(function(n) {
            var it = item(n);
            if (it) {
                it.classList.toggle('cr-hidden', !on);
            }
        });
    }
    form.addEventListener('change', function(e) {
        if (e.target.name === 'thstibackground') {
            licence();
        }
        if (e.target.name) {
            error(e.target.name.replace(/\[.*$/, ''), '');
        }
    });
    licence();

    // After a server-side error, open the first section that has one.
    var start = 0;
    for (var i = 0; i < steps.length; i++) {
        var has = Array.prototype.some.call(steps[i].querySelectorAll('.is-invalid, .invalid-feedback'), function(el) {
            return el.classList.contains('is-invalid') || el.textContent.trim() !== '';
        });
        if (has) {
            start = i;
            reached = steps.length - 1;
            break;
        }
    }
    show(start);
    window.scrollTo(0, 0);
})();
