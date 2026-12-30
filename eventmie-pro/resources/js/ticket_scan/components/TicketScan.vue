<template>
    <div>
        <div v-if="Object.keys(booking).length > 0">
            <div v-if="alreadyCheckedIn" class="alert alert-danger text-center py-4" role="alert">
                <i class="fas fa-ban fa-3x d-block mb-2"></i>
                <h2 class="fw-bold mb-0">{{ trans('em.already_cheked_in') }}</h2>
            </div>
            <div class="card-header py-3">
                <h4 class="card-title mb-0 text-center h4 text-black">{{ booking.event_title }}</h4>
            </div>
            <table class="table mb-0">
                <tbody>
                    <tr>
                        <th class="small">{{ trans('em.customer') }}</th>
                        <td class="small">{{ booking.customer_name }} <small>{{booking.customer_email}}</small></td>
                    </tr>
                    <tr>
                        <th class="small">{{ trans('em.booked_on') }}</th>
                        <td class="small">{{ moment(convert_date_to_local(booking.created_at)).format(date_format.vue_date_format) }}</td>
                    </tr>   
                    <tr>
                        <th class="small">{{ trans('em.payment') }}</th>
                        <td class="small fw-bold">
                            {{ booking.payment_type }} / 
                            <small class="text-success" v-if="booking.is_paid">{{ trans('em.paid') }}</small>
                            <small class="text-danger" v-else>{{ trans('em.unpaid') }}</small>
                        </td>
                    </tr>
                    <tr>
                        <th class="small">{{ trans('em.ticket') }}</th>
                        <td class="small fw-bold">{{ booking.ticket_title }} <strong>{{ ' x '+booking.quantity }}</strong></td>
                    </tr>
                    <tr>
                        <th class="small">{{ trans('em.order') }}</th>
                        <td class="small">{{ booking.order_number }}</td>
                    </tr>
                    <tr>
                        <th class="small">{{ trans('em.checked_in') }}</th>
                        <td class="small fw-bold">
                            <span class="badge bg-success" v-if="booking.checked_in > 0">{{ trans('em.yes') }}</span>
                            <span class="badge bg-secondary" v-else>{{ trans('em.no') }}</span>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div v-else>
            <div class="alert alert-info"><h5><i class="fas fa-qrcode"></i> {{ trans('em.scan_ticket') }}</h5></div>
        </div>

        <div class="alert alert-danger text-center py-4" role="alert" v-if="errorMessage != '' ">
            <i class="fas fa-triangle-exclamation fa-3x d-block mb-2"></i>
            <h2 class="fw-bold mb-0">{{ errorMessage }}</h2>
        </div>

        <qrcode-stream :camera="camera" v-if="hide_scanner <= 0" @decode="onDecode" @init="onInit"></qrcode-stream>
        
        
           
    </div>
    
</template>

<script>

import mixinsFilters from '../../mixins.js';

export default {

    mixins:[
        mixinsFilters
    ],

    props: ['date_format'],
    
    data() {
        return {
            moment     : moment,
            decodedContent  : '',
            errorMessage    : '',
            hide_scanner    : 0,
            booking         : [],
            camera: 'auto',
        }
    },

    computed: {
        alreadyCheckedIn() {
            const booking = this.booking || {};
            const attendees = Array.isArray(booking.attendees) ? booking.attendees : [];
            const firstAttendee = attendees.length > 0 ? attendees[0] : null;

            // For attendee-based tickets the check-in button targets the first attendee.
            if (firstAttendee) {
                return Number(firstAttendee.checked_in) > 0;
            }

            // Bulk orders have no attendee row; only a fully checked-in order is a duplicate.
            const quantity = Number(booking.quantity) || 0;
            return quantity > 0 && Number(booking.checked_in) >= quantity;
        },
    },

    methods: {
        onDecode(content) {
            let decoded = null;
            try {
                decoded = JSON.parse(content);
            } catch (e) {
                this.booking = [];
                this.camera = 'off';
                this.errorMessage = trans('em.ticket') + ' ' + trans('em.not_found');
                let _this = this;
                setTimeout(() => {
                    _this.camera = 'auto';
                }, 2000);
                return;
            }

            if(decoded && Object.keys(decoded).length > 0) {
                this.decodedContent = decoded;
                this.errorMessage = '';
                this.getBooking();
            }
        },

        getBooking() {
            let post_url = route('eventmie.get_booking') ;
            let post_data = {
                'id'            : this.decodedContent.id,
                'order_number'  : this.decodedContent.order_number,
            };
            axios.post(post_url, post_data)
            .then(res => {
                this.booking   = res.data.booking;
                this.errorMessage = '';

                this.VerifyTicket();
            })
            .catch(error => {
            
                this.camera = 'off';
                this.booking = [];
                let serrors = Vue.helpers.axiosErrors(error);
                if (Array.isArray(serrors) && serrors.length) {
                    this.errorMessage = serrors.map(function (item) {
                        return item.msg;
                    }).join(' ');
                } else {
                    this.errorMessage = trans('em.ticket') + ' ' + trans('em.not_found');
                }
                let _this = this;
                setTimeout(()=> {
                    _this.camera = 'auto';
                },3000);
            });
        },

        onInit(promise) {
            promise.then(() => {
                console.log('Successfully initilized! Ready for scanning now!')
            })
            .catch(error => {
                if (error.name === 'NotAllowedError') {
                    this.errorMessage = trans('em.camera_access_required');
                } else if (error.name === 'NotFoundError') {
                    this.errorMessage = trans('em.camera_not_detected');
                } else if (error.name === 'NotSupportedError') {
                    this.errorMessage = trans('em.camera_https_required');
                } else if (error.name === 'NotReadableError') {
                    this.errorMessage = trans('em.camera_not_detected');
                } else if (error.name === 'OverconstrainedError') {
                    this.errorMessage = trans('em.camera_not_detected');
                } else {
                    this.errorMessage = trans('em.camera_not_detected');
                }
            })
        },

        // verify ticket after qr code scanner
        VerifyTicket() {
            const booking = this.booking || {};
            const attendees = Array.isArray(booking.attendees) ? booking.attendees : [];
            const firstAttendee = attendees.length > 0 ? attendees[0] : null;
            const isDuplicate = this.alreadyCheckedIn;

            document.getElementById("booking_id").value                 = booking.id;
            document.getElementById("order_number").value               = booking.order_number;
            document.getElementById('check_in_button').style.display    = 'block';

            this.hide_scanner = 1;

            if(booking.is_bulk == 0)
            {
                document.getElementById("attendee").style.display  =  'block';
                document.getElementById("attendee_id").value      =  firstAttendee ? firstAttendee.id : '';
                document.getElementById("attendee_name").value    =  firstAttendee ? firstAttendee.name : '';

                document.getElementById("attendee_id").disabled   =  firstAttendee ? firstAttendee.checked_in > 0 : false;
            }
            document.getElementById("check_in_button").disabled   =  isDuplicate;

        },

    },

    mounted() {
        document.getElementById("attendee").style.display  =  'none';
          // 2-un-comment-when-testing
        // this.getBookingTesting();
        
    }
}
</script>
