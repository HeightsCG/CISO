<?php
/**
 * Portal actions: every portal action in ApiController is listed here, so a new
 * one cannot be added without a review, and only the portal_ prefix gets past
 * the portal scope in the bootstrap.
 */

$api_source = function () {
    return (string) file_get_contents(ROOT.'/app/controllers/ApiController.php');
};

return array(

    'every portal action in the controller is listed, so a new one cannot slip in unguarded' => function () use ($api_source) {
        preg_match_all('/public function (portal_\w+Action)\(\)/', $api_source(), $matches);

        Assert::same(array(
            'portal_assessmentsAction',
            'portal_foldersAction',
            'portal_evidenceAction',
            'portal_evidence_urlAction',
            'portal_item_evidenceAction',
            'portal_link_evidenceAction',
            'portal_unlink_evidenceAction',
            'portal_delete_evidenceAction',
            'portal_upload_evidenceAction',
            'portal_itemsAction',
            'portal_assessment_scoreAction',
            'portal_save_itemAction',
            'portal_invoicesAction',
            'portal_invoice_urlAction',
            'portal_poam_listAction',
            'portal_poam_item_loadAction',
            'portal_poam_item_saveAction',
            'portal_poam_milestone_saveAction',
            'portal_poam_milestone_deleteAction',
            'portal_poam_evidence_linkAction',
            'portal_poam_evidence_unlinkAction'
        ), $matches[1], 'the portal actions');
    },

    'only the portal prefix gets past the portal scope' => function () {
        $bootstrap = (string) file_get_contents(ROOT.'/app/Bootstrap.php');

        Assert::true(strpos($bootstrap, "\$name === 'apicontroller' && strpos(\$method, 'portal_') === 0") !== false, 'portal_ actions are let through');
        Assert::true(strpos($bootstrap, "\$name === 'apicontroller' && \$method === 'save_profileAction'") !== false, 'a client can save their own profile');
        Assert::true(strpos($bootstrap, "'profilecontroller'") !== false, 'a client can open their own profile');
    }

);
