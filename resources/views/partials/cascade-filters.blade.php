<script>
  // Agency narrows clients; agency and client narrow work orders; work order narrows projects (f-agency / f-client /
  // f-contract / f-project; any of them may be missing).
  (function () {
    const $ = id => document.getElementById(id);
    const agency = $('f-agency'), client = $('f-client'), contract = $('f-contract'), project = $('f-project');
    function narrow(select, test) {
      if (!select) return;
      [...select.options].forEach(o => { if (o.value) { o.hidden = o.disabled = !test(o); } });
      if (select.selectedOptions[0] && select.selectedOptions[0].disabled) select.value = '';
    }
    function update() {
      const a = agency ? agency.value : '', c = client ? client.value : '', k = contract ? contract.value : '';
      narrow(client, o => !a || o.dataset.agency === a);
      const fits = o => (!a || o.dataset.agency === a) && (!c || o.dataset.client === c);
      narrow(contract, fits);
      narrow(project, o => fits(o) && (!k || o.dataset.contract === k));
    }
    [agency, client, contract].forEach(el => el && el.addEventListener('change', update)); update();
  })();
</script>
