// Small UI helpers (no framework needed)
document.addEventListener('DOMContentLoaded', function () {
  // Confirm dangerous actions: <button data-confirm="Are you sure?">
  document.querySelectorAll('[data-confirm]').forEach(function (el) {
    el.addEventListener('click', function (ev) {
      if (!window.confirm(el.getAttribute('data-confirm'))) ev.preventDefault();
    });
  });

  // Fill the amount from the chosen charity service: <option data-value="12500">
  var service = document.getElementById('service_id');
  var amount = document.getElementById('requested_amount');
  if (service && amount) {
    service.addEventListener('change', function () {
      var opt = service.options[service.selectedIndex];
      if (opt && opt.dataset.value) amount.value = opt.dataset.value;
    });
  }

  // Show/hide the charity-only fields on the register page
  var role = document.getElementById('role');
  var box = document.getElementById('charityFields');
  var pbox = document.getElementById('patientFields');
  if (role && box && pbox) {
    var toggle = function () {
      var isCharity = role.value === 'charity';
      box.classList.toggle('d-none', !isCharity);
      pbox.classList.toggle('d-none', isCharity);
      box.querySelectorAll('input,textarea,select').forEach(function (i) { i.disabled = !isCharity; });
      pbox.querySelectorAll('input,textarea,select').forEach(function (i) { i.disabled = isCharity; });
    };
    role.addEventListener('change', toggle);
    toggle();
  }
});