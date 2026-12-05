<?php

namespace App\Http\Controllers\Field;

use App\Http\Controllers\Controller;
use App\Modules\Field\Enums\OrderStatus;
use App\Modules\Field\FieldModule;
use App\Modules\Field\Models\WorkOrder;
use App\Modules\Field\Services\FieldException;
use App\Modules\Field\Services\OrderReport;
use App\Modules\Field\Services\WorkOrderService;
use App\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * The customer's page of a work order report (no login, signed link) and its PDF. Only done orders have a report.
 * The page also shows the order's charge (with the Caixa) and lets the customer sign when nobody signed at the place.
 */
class OrderReportController extends Controller
{
    public function show(int $order, OrderReport $reports): View
    {
        return view('field.report', $reports->data($this->order($order)));
    }

    /** The customer's stars and comment (once), then back to the report. */
    public function rate(Request $request, int $order, OrderReport $reports, WorkOrderService $orders): RedirectResponse
    {
        $data = $request->validate([
            'rating' => ['required', 'integer', 'between:1,5'],
            'comment' => ['nullable', 'string', 'max:1000'],
        ]);

        $record = $this->order($order);
        $orders->rate($record, (int) $data['rating'], $data['comment'] ?? null);

        return redirect()->to($reports->url($record).'#rating');
    }

    /** The customer signs the done order on the link (only when nobody signed it at the place). */
    public function sign(Request $request, int $order, OrderReport $reports, WorkOrderService $orders): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'signature' => ['required', 'string', 'starts_with:data:image/png;base64,', 'max:7000000'],
        ], ['signature.required' => __('field.quote_page.signature_required')], [
            'name' => __('field.quote_page.your_name'),
            'signature' => __('field.quote_page.signature'),
        ]);

        $record = $this->order($order);

        try {
            $orders->signOnLink($record, (string) $data['name'], (string) $data['signature'], ['ip' => $request->ip(), 'device' => (string) $request->userAgent()]);
        } catch (FieldException $exception) {
            return redirect()->to($reports->url($record).'#sign')->withErrors(['signature' => $exception->getMessage()]);
        }

        return redirect()->to($reports->url($record).'#sign');
    }

    public function pdf(int $order, OrderReport $reports): Response
    {
        $record = $this->order($order);

        return response($reports->pdf($record), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$reports->fileName($record).'"',
        ]);
    }

    protected function order(int $id): WorkOrder
    {
        abort_unless(app(TenantContext::class)->get()->license()->hasModule(FieldModule::KEY), 404);

        $order = WorkOrder::query()->find($id);
        abort_if($order === null || $order->status !== OrderStatus::Done, 404);

        return $order;
    }
}
