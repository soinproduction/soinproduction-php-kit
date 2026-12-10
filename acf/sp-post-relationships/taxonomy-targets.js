(function () {
    const Relationship = acf.getFieldType('relationship');
    if (!Relationship) return;
    acf.registerFieldType(Relationship.extend({
        type: 'sp_relationship_targets',
        getAjaxData: function () {
            const data = Relationship.prototype.getAjaxData.call(this);
            data.action = 'sp_relationship_targets/query';
            return data;
        }
    }));
})();
