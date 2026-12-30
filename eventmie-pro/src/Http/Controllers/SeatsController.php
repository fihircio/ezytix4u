<?php
namespace Classiebit\Eventmie\Http\Controllers;
use App\Http\Controllers\Controller; 
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Classiebit\Eventmie\Models\Seat;
use Carbon\Carbon;
use Classiebit\Eventmie\Models\Ticket;
use Classiebit\Eventmie\Models\Event;
use Illuminate\Support\Facades\Auth;


class SeatsController extends Controller
{
    /**
     * Create a new controller instance.
     *
     * @return void
     */
    public function __construct()
    {
        // language change
        $this->middleware('common');
    
        // authenticate except login_first
        $this->middleware('auth');

    }
    
    /**
     *  save seat
     */
    public function save_seats(Request $request)
    {
        // 1. validate data
        $request->validate([
            'seatchart_id'   => 'required|numeric|gt:0',
            'event_id'       => 'required|numeric|gt:0',
            'ticket_id'      => 'required|numeric|gt:0',
            
            'coordinates'    => 'required|array',
            'coordinates.*'  => 'required', 

            'ids'            => 'required|array',
            
            'seat_names'     => 'required|array',
            'seat_names.*'   => 'required', 

        ]);

        // ownership: only the event owner (or admin) may edit its seats,
        // and the ticket must belong to that event
        $event  = Event::where(['id' => $request->event_id, 'user_id' => Auth::id()])->first();
        $ticket = Ticket::where(['id' => $request->ticket_id, 'event_id' => $request->event_id])->first();
        if ((empty($event) && !Auth::user()->hasRole('admin')) || empty($ticket))
        {
            return response()->json(['status' => false, 'error' => __('eventmie-pro::em.unauthorized')], Response::HTTP_FORBIDDEN);
        }

        $params      = [];
        $coordinates = $request->coordinates;
        
        //prepare data
        foreach($coordinates as $key => $value)
        {
            $params['seatchart_id'] = $request->seatchart_id;
            $params['ticket_id']    = $request->ticket_id;
            $params['event_id']     = $request->event_id; 
            $params['coordinates']  = $value; 
            $params['name']         = $request->seat_names[$key]; 
            $params['created_at']   = Carbon::now()->toDateTimeString();
            $params['updated_at']   = Carbon::now()->toDateTimeString();

            //save seats
            Seat::updateOrCreate(
                [   
                    'id' => $request->ids[$key]
                ],
                $params
            );
        
        }

        $ticket     = Ticket::with(['seatchart', 
                        'seatchart.seats'  => function ($query) {
                            // $query->where(['status' => 1]);
                        }
                    ])->where(['id' => $request->ticket_id])->first();


        return response()->json(['status' => true, 'ticket' => $ticket]);
        
    }



    /**
     * Whether the signed-in user may manage seats for a ticket:
     * admins, or the owner of the ticket's event.
     */
    protected function canManageTicket($ticket_id)
    {
        if (Auth::user() && Auth::user()->hasRole('admin'))
            return true;

        $ticket = Ticket::where(['id' => $ticket_id])->first();
        if (empty($ticket))
            return false;

        return Event::where(['id' => $ticket->event_id, 'user_id' => Auth::id()])->exists();
    }

    protected function unauthorizedJson()
    {
        return response()->json(['status' => false, 'error' => __('eventmie-pro::em.unauthorized')], Response::HTTP_FORBIDDEN);
    }

    /**
     *  delete seat
     */
    public function delete_seat(Request $request)
    {
        // 1. validate data
        $request->validate([
            'seat_id'        => 'required|numeric|gt:0',
            'ticket_id'      => 'required|numeric|gt:0',
        ]);

        // ownership: only the event owner (or admin) may delete seats
        if (!$this->canManageTicket($request->ticket_id))
            return $this->unauthorizedJson();

       $seat = Seat::with(['attendees'])->where(['id'=> $request->seat_id])->first();
        
       if(empty($seat))
            return response()->json(['status' => false, 'error' => __('eventmie-pro::em.seat_not_found')]);

        // the seat must belong to the ticket
        if ($seat->ticket_id != $request->ticket_id)
            return $this->unauthorizedJson();
            
        // seat will be not deleted if have bookings
       if($seat->attendees->isNotEmpty())
            return response()->json(['status' => false, 'error' => __('eventmie-pro::em.seat_cannot_delete')]);

        Seat::where(['id'=> $request->seat_id])->delete();

        $ticket     = Ticket::with(['seatchart', 
                            'seatchart.seats'  => function ($query) {
                                // $query->where(['status' => 1]);
                            }
                    ])->where(['id' => $request->ticket_id])->first();


        return response()->json(['status' => true, 'ticket' => $ticket]);
    }

    /**
     *  disable seat
     */
    public function disable_seat(Request $request)
    {
        // 1. validate data
        $request->validate([
            'seat_id'        => 'required|numeric|gt:0',
            'ticket_id'      => 'required|numeric|gt:0',
        ]);

        if (!$this->canManageTicket($request->ticket_id))
            return $this->unauthorizedJson();

        $params = [
            'status' => 0
        ];

        Seat::where(['id'=> $request->seat_id, 'ticket_id' => $request->ticket_id])->update($params);

        $ticket     = Ticket::with(['seatchart', 
                            'seatchart.seats'  => function ($query) {
                                // $query->where(['status' => 1]);
                            }
                    ])->where(['id' => $request->ticket_id])->first();

        return response()->json(['status' => true, 'ticket' => $ticket]);
    }

    /**
     *  enable seat
     */
    public function enable_seat(Request $request)
    {
        // 1. validate data
        $request->validate([
            'seat_id'        => 'required|numeric|gt:0',
            'ticket_id'      => 'required|numeric|gt:0',
        ]);

        if (!$this->canManageTicket($request->ticket_id))
            return $this->unauthorizedJson();

        $params = [
            'status' => 1
        ];

        Seat::where(['id'=> $request->seat_id, 'ticket_id' => $request->ticket_id])->update($params);

        $ticket     = Ticket::with(['seatchart', 
                            'seatchart.seats'  => function ($query) {
                                // $query->where(['status' => 1]);
                            }
                    ])->where(['id' => $request->ticket_id])->first();

        return response()->json(['status' => true, 'ticket' => $ticket]);
    }
    
    /**
     *  delete seat
     */
    public function delete_all_seat(Request $request)
    {
        // 1. validate data
        $request->validate([
            'ticket_id'      => 'required|numeric|gt:0',
        ]);

        if (!$this->canManageTicket($request->ticket_id))
            return $this->unauthorizedJson();

       $s = Seat::where(['ticket_id'=> $request->ticket_id])->delete();

        $ticket     = Ticket::with(['seatchart', 
                            'seatchart.seats'  => function ($query) {
                                // $query->where(['status' => 1]);
                            }
                    ])->where(['id' => $request->ticket_id])->first();


        return response()->json(['status' => true, 'ticket' => $ticket]);
    }
}
